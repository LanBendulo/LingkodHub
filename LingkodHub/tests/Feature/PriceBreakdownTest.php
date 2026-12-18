<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\PriceAdjustment;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Price changes and repair quotes split into labour and parts, and provider prices set before a typical
 * range changed (kept, but flagged until the provider changes them).
 */
class PriceBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // Santos: Window Cleaning 370, Faucet Repair 320 per faucet, Outlet Repair 300, Leak Repair 250 (inspection)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        $this->santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function jobInProgress(string $service, int $quantity = 1): Booking
    {
        $offering = $this->santos->providerServices()->whereHas('service', fn ($q) => $q->where('name', $service))->firstOrFail();
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $offering->id, 'quantity' => $quantity,
            'booking_date' => '2026-12-14', 'booking_time' => '10:00',
            'address' => '12 Rizal St', 'barangay' => 'Buhangin Proper', 'notes' => 'Kitchen faucet keeps dripping.', 'payment_method' => 'cash',
        ])->assertCreated()->json('data.id');
        foreach (['accept', 'start'] as $step) {
            $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$id}/{$step}")->assertOk();
        }

        return Booking::findOrFail($id);
    }

    private function propose(Booking $booking, array $data)
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/price-change", $data + ['reason' => 'The cartridge was cracked.']);
    }

    public function test_price_change_lists_labour_and_parts(): void
    {
        $booking = $this->jobInProgress('Faucet Repair', 2); // 2 x 320 = 640

        $this->propose($booking, ['labor' => 500, 'parts' => [['name' => '', 'quantity' => 0, 'price' => -1]]])
            ->assertJsonValidationErrors(['parts.0.name', 'parts.0.quantity', 'parts.0.price']);
        $this->propose($booking, ['labor' => 0])->assertJsonValidationErrors(['price' => 'labour, parts or both']);
        $this->propose($booking, ['parts' => [['name' => 'Cartridge', 'quantity' => 1, 'price' => 300]]])->assertJsonValidationErrors('labor');
        $this->propose($booking, ['labor' => 500, 'parts' => array_fill(0, 21, ['name' => 'Washer', 'quantity' => 1, 'price' => 5])])
            ->assertJsonValidationErrors(['parts' => 'at most 20']);

        $this->propose($booking, ['labor' => 500, 'parts' => [
            ['name' => '  Faucet cartridge ', 'quantity' => 2, 'price' => 180],
            ['name' => 'Teflon tape', 'quantity' => 1, 'price' => 25.5],
        ]])->assertOk()
            ->assertJsonPath('data.priceAdjustments.0.proposedPrice', 885.5)
            ->assertJsonPath('data.priceAdjustments.0.labor', 500)
            ->assertJsonPath('data.priceAdjustments.0.partsTotal', 385.5)
            ->assertJsonPath('data.priceAdjustments.0.parts.0', ['name' => 'Faucet cartridge', 'quantity' => 2, 'price' => 180, 'amount' => 360])
            ->assertJsonPath('data.priceAdjustments.0.parts.1.amount', 25.5);

        $message = User::firstWhere('email', 'resident@demo.com')->notifications()->get()
            ->firstWhere('data.kind', 'booking.price-proposed')->data['message'];
        $this->assertStringContainsString('₱640.00 → ₱885.50, labour ₱500.00 + parts ₱385.50 (The cartridge was cracked.)', $message);

        // Approved: the resident's view still says what was booked, and that the price changed on site.
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/price-change/respond", ['decision' => 'approve'])->assertOk()
            ->assertJsonPath('data.servicePrice', 885.5)
            ->assertJsonPath('data.unitPrice', 320)
            ->assertJsonPath('data.priceChanged', true);
    }

    public function test_a_total_without_a_breakdown_is_still_accepted(): void
    {
        $booking = $this->jobInProgress('Window Cleaning');

        $this->propose($booking, ['price' => 450])->assertOk()
            ->assertJsonPath('data.priceAdjustments.0.proposedPrice', 450)
            ->assertJsonPath('data.priceAdjustments.0.labor', null)
            ->assertJsonPath('data.priceAdjustments.0.parts', null)
            ->assertJsonPath('data.priceChanged', false);
        $this->assertNull(PriceAdjustment::sole()->parts);
    }

    public function test_quote_with_parts_must_be_more_than_the_inspection_fee(): void
    {
        $booking = $this->jobInProgress('Leak Repair'); // inspection fee 250

        $this->propose($booking, ['labor' => 150, 'parts' => [['name' => 'Pipe fitting', 'quantity' => 1, 'price' => 100]]])
            ->assertJsonValidationErrors(['price' => 'must be more than ₱250.00']);
        $this->propose($booking, ['labor' => 900, 'parts' => [['name' => 'PVC pipe 1 m', 'quantity' => 1, 'price' => 350]]])->assertOk()
            ->assertJsonPath('data.priceAdjustments.0.kind', 'quote')
            ->assertJsonPath('data.priceAdjustments.0.proposedPrice', 1250);
    }

    public function test_prices_outside_a_changed_range_are_kept_but_flagged(): void
    {
        $faucet = Service::firstWhere('name', 'Faucet Repair'); // now ₱400–₱1,700; Santos still charges ₱320
        $offering = $this->santos->providerServices()->where('service_id', $faucet->id)->firstOrFail();
        $flag = fn () => collect($this->as('provider@demo.com')->getJson('/api/provider/services')->assertOk()->json('data.services'))
            ->firstWhere('name', 'Faucet Repair')['outOfRange'];

        $this->assertTrue($flag());
        $this->assertFalse(collect($this->as('provider@demo.com')->getJson('/api/provider/services')->json('data.services'))
            ->firstWhere('name', 'Window Cleaning')['outOfRange']);

        // Still bookable, and other changes still work without touching the price.
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$offering->id}", ['experience' => 'Fixed faucets for 8 years.'])->assertOk();
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$offering->id}", ['price' => 320])
            ->assertJsonValidationErrors(['price' => 'between ₱400 and ₱1,700']);
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$offering->id}", ['price' => 450])->assertOk();
        $this->assertFalse($flag());
    }
}
