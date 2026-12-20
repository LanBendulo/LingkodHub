<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

/** Extra work agreed on site (price changes the resident approves) and the provider's proof-of-work photos. */
class PriceAndPhotosTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $leakRepair;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning 370)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
        $this->leakRepair = $this->santos->providerServices()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))->firstOrFail();

        $this->as('admin@demo.com')->putJson('/api/admin/settings/payments', [
            'platform_fee' => 30, 'gcash_account_name' => 'LingkodHub Davao', 'gcash_number' => '09171234567',
        ])->assertOk();
    }

    protected function tearDown(): void
    {
        // Photos go to the real private disk (fakes can't make signed links); remove them.
        Storage::disk('local')->delete(\App\Models\BookingImage::query()->get()->map->getRawOriginal('image_path')->all());
        parent::tearDown();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    /** A Window Cleaning booking (₱370 + ₱30 fee) taken up to "in progress". */
    private function jobInProgress(string $method = 'cash', bool $paid = false): Booking
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => '2026-12-14',
            'booking_time' => '10:00',
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Kitchen sink is leaking.',
            'payment_method' => $method,
        ])->assertCreated()->json('data.id');
        $booking = Booking::findOrFail($id);

        $this->provider('accept', $booking)->assertOk();
        if ($paid) {
            $this->pay($booking, 'GC11112222')->assertOk();
            $this->as('admin@demo.com')->postJson("/api/admin/payments/{$booking->payment->id}/verify")->assertOk();
        }
        $this->provider('start', $booking)->assertOk();

        return $booking->refresh();
    }

    private function provider(string $action, Booking $booking, array $data = [])
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}", $data);
    }

    private function respond(Booking $booking, string $decision, ?string $note = null)
    {
        return $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/price-change/respond", ['decision' => $decision, 'note' => $note]);
    }

    private function pay(Booking $booking, string $reference, ?int $paymentId = null)
    {
        return $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/payment", ['reference_number' => $reference, 'payment_id' => $paymentId]);
    }

    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->all();
    }

    private function photos(Booking $booking, array $data, string $email = 'provider@demo.com')
    {
        return $this->as($email)->post("/api/provider/bookings/{$booking->id}/photos", $data, ['Accept' => 'application/json']);
    }

    public function test_provider_adds_and_removes_work_photos_while_working(): void
    {
        $booking = $this->jobInProgress();
        // The private disk is the real one, which may already hold photos (e.g. from DemoDataSeeder): count only new ones.
        $already = count(Storage::disk('local')->files('booking-images'));

        $this->photos($booking, [])->assertJsonValidationErrors(['stage', 'images']);
        $this->photos($booking, ['stage' => 'before', 'images' => [UploadedFile::fake()->image('a.jpg')]])->assertJsonValidationErrors('stage');
        $this->photos($booking, ['stage' => 'during', 'images' => array_fill(0, 6, UploadedFile::fake()->image('a.jpg'))])
            ->assertJsonValidationErrors(['images' => 'up to 5']);
        $this->photos($booking, ['stage' => 'during', 'images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])
            ->assertJsonValidationErrors('images.0');

        $this->photos($booking, [
            'stage' => 'during', 'caption' => 'Old pipe was cracked',
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertOk()
            ->assertJsonPath('message', '2 photos added.')
            ->assertJsonPath('data.images.0.stage', 'during')
            ->assertJsonPath('data.images.0.caption', 'Old pipe was cracked')
            ->assertJsonPath('data.images.0.by', 'provider')
            ->assertJsonPath('data.images.0.canDelete', true);
        $this->assertCount($already + 2, Storage::disk('local')->files('booking-images'));

        // Residents see them (and can't add or remove any); other providers can't touch the booking.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonCount(2, 'data.images')->assertJsonPath('data.images.0.canDelete', false);
        $this->photos($booking, ['stage' => 'after', 'images' => [UploadedFile::fake()->image('a.jpg')]], 'resident@demo.com')->assertForbidden();

        $imageId = $booking->images()->first()->id;
        $this->as('provider@demo.com')->deleteJson("/api/provider/bookings/{$booking->id}/photos/{$imageId}")->assertOk()
            ->assertJsonCount(1, 'data.images');
        $this->assertCount($already + 1, Storage::disk('local')->files('booking-images'));
        $this->as('provider@demo.com')->deleteJson("/api/provider/bookings/{$booking->id}/photos/{$imageId}")->assertNotFound();

        // At most 20 work photos per job.
        foreach (range(1, 3) as $i) {
            $this->photos($booking, ['stage' => 'during', 'images' => array_fill(0, 5, UploadedFile::fake()->image("p{$i}.jpg"))])->assertOk();
        }
        $this->photos($booking, ['stage' => 'after', 'images' => array_fill(0, 5, UploadedFile::fake()->image('x.jpg'))])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'up to 20'));

        // After the job is marked done, photos are locked.
        $this->photos($booking, ['stage' => 'after', 'images' => [UploadedFile::fake()->image('done.jpg')]])->assertOk();
        $this->provider('complete', $booking)->assertOk()->assertJsonPath('data.can.addPhotos', false);
        $this->photos($booking, ['stage' => 'after', 'images' => [UploadedFile::fake()->image('late.jpg')]])->assertStatus(409);
        $this->as('provider@demo.com')->deleteJson("/api/provider/bookings/{$booking->id}/photos/{$booking->images()->first()->id}")
            ->assertStatus(409);
    }

    public function test_cash_job_price_change_is_proposed_and_approved(): void
    {
        $booking = $this->jobInProgress();

        $this->provider('price-change', $booking, [])->assertJsonValidationErrors(['price', 'reason']);
        $this->provider('price-change', $booking, ['price' => 370, 'reason' => 'Same price'])->assertJsonValidationErrors(['price' => 'already the price']);
        $this->provider('price-change', $booking, ['price' => 520, 'reason' => 'Faucet cartridge had to be replaced.'])->assertOk()
            ->assertJsonPath('data.priceAdjustments.0.status', 'pending')
            ->assertJsonPath('data.priceAdjustments.0.difference', 150)
            ->assertJsonPath('data.can.proposePrice', false)
            ->assertJsonPath('data.can.withdrawPrice', true);
        $this->provider('price-change', $booking, ['price' => 600, 'reason' => 'Even more work.'])->assertStatus(409);
        $this->assertContains('booking.price-proposed', $this->kinds('resident@demo.com'));

        // Can't be marked done while the resident hasn't answered.
        $this->addAfterPhoto($booking->id);
        $this->provider('complete', $booking)->assertStatus(409);

        // The resident declines: nothing changes.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")->assertJsonPath('data.can.respondToPrice', true);
        $this->respond($booking, 'maybe')->assertJsonValidationErrors('decision');
        $this->respond($booking, 'decline', 'Let us talk first.')->assertOk()
            ->assertJsonPath('data.totalAmount', 400)
            ->assertJsonPath('data.priceAdjustments.0.status', 'declined')
            ->assertJsonPath('data.priceAdjustments.0.responseNote', 'Let us talk first.');
        $this->assertContains('booking.price-declined', $this->kinds('provider@demo.com'));
        $this->respond($booking, 'approve')->assertStatus(409);

        // Withdrawn proposals can't be answered either.
        $this->provider('price-change', $booking, ['price' => 480, 'reason' => 'Agreed in chat: new cartridge only.'])->assertOk();
        $this->provider('price-change/withdraw', $booking)->assertOk()->assertJsonPath('data.priceAdjustments.1.status', 'withdrawn');
        $this->provider('price-change/withdraw', $booking)->assertStatus(409);

        // Approved: the total and the cash due change.
        $this->provider('price-change', $booking, ['price' => 480, 'reason' => 'Agreed in chat: new cartridge only.'])->assertOk();
        $this->respond($booking, 'approve')->assertOk()
            ->assertJsonPath('data.servicePrice', 480)
            ->assertJsonPath('data.totalAmount', 510)
            ->assertJsonPath('data.payment.amount', 510)
            ->assertJsonPath('data.payment.stage', 'cash-due')
            ->assertJsonCount(0, 'data.extraPayments');
        $this->assertContains('booking.price-approved', $this->kinds('provider@demo.com'));

        // Once the cash is recorded the price can't go up (lowering it is a partial refund: PartialRefundTest).
        $this->provider('payment/confirm-cash', $booking)->assertOk()->assertJsonPath('data.payment.amount', 510);
        $this->provider('price-change', $booking, ['price' => 600, 'reason' => 'Forgot something.'])
            ->assertJsonValidationErrors(['price' => 'already paid ₱510.00 in cash']);

        $this->provider('complete', $booking)->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertOk();
        $this->as('provider@demo.com')->getJson('/api/provider/earnings')
            ->assertJsonPath('data.balance.cashCollected', 510)
            ->assertJsonPath('data.balance.cashFees', 30);

        // Only the booking's own people.
        $this->as('resident@demo.com')->postJson("/api/provider/bookings/{$booking->id}/price-change", ['price' => 1, 'reason' => 'nope nope'])->assertForbidden();
    }

    public function test_paid_ewallet_job_price_increase_becomes_an_extra_charge(): void
    {
        $booking = $this->jobInProgress('gcash', paid: true);

        $this->provider('price-change', $booking, ['price' => 520, 'reason' => 'Faucet cartridge had to be replaced.'])->assertOk();
        $extra = $this->respond($booking, 'approve')->assertOk()
            ->assertJsonPath('data.totalAmount', 550)
            ->assertJsonPath('data.payment.amount', 400)
            ->assertJsonPath('data.payment.stage', 'paid')
            ->assertJsonPath('data.extraPayments.0.kind', 'extra')
            ->assertJsonPath('data.extraPayments.0.amount', 150)
            ->assertJsonPath('data.extraPayments.0.stage', 'awaiting-payment')
            ->assertJsonPath('data.extraPayments.0.payTo.accountNumber', '09171234567')
            ->assertJsonPath('data.can.pay', true)
            ->json('data.extraPayments.0');

        // The resident pays the difference; the admin checks it like any GCash payment.
        $this->pay($booking, 'GC33334444', $extra['id'])->assertOk()->assertJsonPath('data.extraPayments.0.stage', 'for-verification');
        $this->as('admin@demo.com')->getJson('/api/admin/payments')->assertJsonPath('data.0.kind', 'extra');
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$extra['id']}/verify")->assertOk();

        // Earnings count everything paid, once the job is confirmed.
        $this->addAfterPhoto($booking->id);
        $this->provider('complete', $booking)->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertOk();
        $this->as('provider@demo.com')->getJson('/api/provider/earnings')
            ->assertJsonPath('data.balance.ewalletEarnings', 520)
            ->assertJsonPath('data.balance.balance', 520);
    }

    public function test_unpaid_ewallet_job_just_changes_the_amount_and_cancelling_refunds_everything_paid(): void
    {
        // Not paid yet: the amount to send changes, even downwards.
        $unpaid = $this->jobInProgress('gcash');
        $this->provider('price-change', $unpaid, ['price' => 300, 'reason' => 'Smaller job than expected.'])->assertOk();
        $this->respond($unpaid, 'approve')->assertOk()
            ->assertJsonPath('data.payment.amount', 330)
            ->assertJsonPath('data.payment.stage', 'awaiting-payment')
            ->assertJsonCount(0, 'data.extraPayments');

        // Paid, then an extra charge paid too: cancelling makes both refunds due.
        $paid = Booking::findOrFail($this->jobInProgressAt('13:00'));
        $this->provider('price-change', $paid, ['price' => 470, 'reason' => 'Extra fitting needed.'])->assertOk();
        $extraId = $this->respond($paid, 'approve')->json('data.extraPayments.0.id');
        $this->pay($paid, 'GC55556666', $extraId)->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$extraId}/verify")->assertOk();

        // A proposal still waiting is closed when the booking is cancelled.
        $this->provider('price-change', $paid, ['price' => 500, 'reason' => 'One more thing.'])->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/bookings/{$paid->id}/cancel", ['reason' => 'Provider could not finish.'])->assertOk()
            ->assertJsonPath('data.payment.stage', 'refund-due')
            ->assertJsonPath('data.extraPayments.0.stage', 'refund-due');
        $this->as('admin@demo.com')->getJson('/api/admin/payments?tab=refunds')->assertJsonPath('meta.counts.refunds', 2);
        $this->assertSame(['approved', 'withdrawn'], $paid->priceAdjustments()->pluck('status')->all());
        $this->assertSame(2, Payment::query()->where('booking_id', $paid->id)->where('status', 'paid')->count());
    }

    /** Second paid GCash job (another slot), in progress. Returns its id. */
    private function jobInProgressAt(string $time): int
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id, 'booking_date' => '2026-12-14', 'booking_time' => $time,
            'address' => '12 Rizal St', 'barangay' => 'Buhangin Proper', 'notes' => 'Bathroom tap.', 'payment_method' => 'gcash',
        ])->assertCreated()->json('data.id');
        $booking = Booking::findOrFail($id);
        $this->provider('accept', $booking)->assertOk();
        $this->pay($booking, 'GC77778888')->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$booking->payment->id}/verify")->assertOk();
        $this->provider('start', $booking)->assertOk();

        return $id;
    }
}
