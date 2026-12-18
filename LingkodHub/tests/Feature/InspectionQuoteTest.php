<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingImage;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

/**
 * Repairs whose cause is unknown until someone looks (Leak Repair, Panel Upgrade, ...) are booked as an
 * inspection: the resident pays the provider's inspection fee, and the provider quotes the repair on site.
 */
class InspectionQuoteTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $leakRepair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // provider Santos Home Services: Leak Repair with a ₱250 inspection fee
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->leakRepair = ProviderProfile::firstWhere('business_name', 'Santos Home Services')->providerServices()
            ->whereHas('service', fn ($q) => $q->where('name', 'Leak Repair'))->firstOrFail();

        $this->as('admin@demo.com')->putJson('/api/admin/settings/payments', [
            'platform_fee' => 30, 'gcash_account_name' => 'LingkodHub Davao', 'gcash_number' => '09171234567',
        ])->assertOk();
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->delete(BookingImage::query()->get()->map->getRawOriginal('image_path')->all());
        parent::tearDown();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function book(array $extra = [])
    {
        return $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => '2026-12-14',
            'booking_time' => '10:00',
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Water stain on the ceiling.',
            'payment_method' => 'cash',
            ...$extra,
        ]);
    }

    private function inspectionInProgress(): Booking
    {
        $booking = Booking::findOrFail($this->book()->assertCreated()->json('data.id'));
        $this->provider('accept', $booking)->assertOk();
        $this->provider('start', $booking)->assertOk();

        return $booking->refresh();
    }

    private function provider(string $action, Booking $booking, array $data = [])
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}", $data);
    }

    private function respond(Booking $booking, string $decision)
    {
        return $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/price-change/respond", ['decision' => $decision]);
    }

    private function quote(Booking $booking, float $price, string $reason = 'Cracked pipe behind the wall, needs a new section.')
    {
        return $this->provider('price-change', $booking, ['price' => $price, 'reason' => $reason]);
    }

    /** Notification titles a user received (all share one timestamp here, since time is frozen). */
    private function titles(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.title')->all();
    }

    public function test_booking_charges_the_inspection_fee_and_ignores_quantity(): void
    {
        $this->book(['quantity' => 3])->assertCreated()
            ->assertJsonPath('message', 'Inspection request sent. The provider will confirm it soon, then quote the repair after checking.')
            ->assertJsonPath('data.pricing', 'quote')
            ->assertJsonPath('data.quantity', 1)
            ->assertJsonPath('data.unitPrice', 250)
            ->assertJsonPath('data.totalAmount', 280)
            ->assertJsonPath('data.quote.status', 'waiting')
            ->assertJsonPath('data.quote.inspectionFee', 250)
            ->assertJsonPath('data.quote.amount', null)
            ->assertJsonPath('data.quote.inspectionOnly', true);

        $this->assertTrue(Booking::sole()->quote_based);
    }

    public function test_provider_quotes_the_repair_and_the_resident_accepts(): void
    {
        $booking = $this->inspectionInProgress();

        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")
            ->assertJsonPath('data.can.sendQuote', true)
            ->assertJsonPath('data.can.proposePrice', false);

        // The quote covers the whole repair, so it must be more than the fee already charged.
        $this->quote($booking, 250)->assertJsonValidationErrors(['price' => 'inspection fee already part of it']);
        $this->quote($booking, 900)->assertOk()
            ->assertJsonPath('message', 'Quote sent. The resident will accept or decline it.')
            ->assertJsonPath('data.priceAdjustments.0.kind', 'quote')
            ->assertJsonPath('data.quote.status', 'pending')
            ->assertJsonPath('data.quote.amount', 900)
            ->assertJsonPath('data.can.sendQuote', false);
        $this->assertContains('Quote to review', $this->titles('resident@demo.com'));

        $this->respond($booking, 'approve')->assertOk()
            ->assertJsonPath('message', 'Quote accepted. The provider can start the repair.')
            ->assertJsonPath('data.totalAmount', 930)
            ->assertJsonPath('data.quote.status', 'approved')
            ->assertJsonPath('data.quote.inspectionOnly', false);
        $this->assertContains('Quote accepted', $this->titles('provider@demo.com'));

        // After that, the job works like any other: extra work is an ordinary price change.
        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")
            ->assertJsonPath('data.can.sendQuote', false)
            ->assertJsonPath('data.can.proposePrice', true);
        $this->quote($booking, 1000, 'A second leak under the sink.')->assertOk()
            ->assertJsonPath('data.priceAdjustments.1.kind', 'change'); // oldest first
        $this->respond($booking, 'decline')->assertOk();

        // A repaired job still needs an "after" photo.
        $this->provider('complete', $booking)->assertStatus(422);
        $this->addAfterPhoto($booking->id);
        $this->provider('complete', $booking)->assertOk()
            ->assertJsonPath('message', 'Marked as done. The resident has 48 hours to confirm it.');
        $this->assertContains('Please confirm the job is done', $this->titles('resident@demo.com'));
    }

    public function test_declined_quote_can_be_revised_or_the_visit_ends_as_inspection_only(): void
    {
        $booking = $this->inspectionInProgress();

        $this->quote($booking, 1500)->assertOk();
        $this->respond($booking, 'decline')->assertOk()
            ->assertJsonPath('message', 'Quote declined. You pay the inspection fee only, unless you accept a new quote.')
            ->assertJsonPath('data.totalAmount', 280)
            ->assertJsonPath('data.quote.status', 'declined');
        $this->assertContains('Quote declined', $this->titles('provider@demo.com'));

        // A revised quote is still a quote.
        $this->quote($booking, 1200, 'Cheaper fix: patch instead of replacing.')->assertOk()
            ->assertJsonPath('data.priceAdjustments.1.kind', 'quote')
            ->assertJsonPath('data.quote.amount', 1200);
        $this->provider('complete', $booking)->assertStatus(409); // waiting for the resident
        $this->provider('price-change/withdraw', $booking)->assertOk();
        $this->assertContains('Quote withdrawn', $this->titles('resident@demo.com'));

        // Inspection only: a photo of what was found is enough; an "after" photo isn't needed.
        $this->provider('complete', $booking)->assertStatus(422)
            ->assertJsonPath('message', 'Add at least one photo of what you found before finishing the visit.');
        $this->as('provider@demo.com')->post("/api/provider/bookings/{$booking->id}/photos", [
            'stage' => 'during', 'images' => [UploadedFile::fake()->image('found.jpg')],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->provider('complete', $booking)->assertOk()
            ->assertJsonPath('message', 'Visit finished as inspection only. The resident has 48 hours to confirm it.')
            ->assertJsonPath('data.status', 'for-confirmation')
            ->assertJsonPath('data.totalAmount', 280);
        $this->assertContains('Please confirm the inspection', $this->titles('resident@demo.com'));

        $history = $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")->json('data.history');
        $this->assertSame('Inspection only: no repair was done, so only the inspection fee is charged.',
            collect($history)->firstWhere('status', 'for-confirmation')['remarks']);
    }

    public function test_provider_cannot_set_an_inspection_fee_outside_its_range(): void
    {
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$this->leakRepair->id}", ['price' => 100])
            ->assertJsonValidationErrors(['price' => 'The inspection fee for Leak Repair must be between ₱150 and ₱350.']);
    }
}
