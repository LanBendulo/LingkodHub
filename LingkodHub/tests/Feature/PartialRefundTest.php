<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

/**
 * Partial refunds: the job still counts as done, but part of what the resident paid goes back.
 * From a price lowered after paying, or an admin settling a reported problem with an amount off.
 * The provider's share pays for it (LingkodHub keeps its fee); on cash jobs it is charged to the provider's balance.
 */
class PartialRefundTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $windowCleaning;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning 370)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->windowCleaning = ProviderProfile::firstWhere('business_name', 'Santos Home Services')->providerServices()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))->firstOrFail();

        $this->as('admin@demo.com')->putJson('/api/admin/settings/payments', [
            'platform_fee' => 30, 'gcash_account_name' => 'LingkodHub Davao', 'gcash_number' => '09171234567',
        ])->assertOk();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    /** A Window Cleaning booking (₱370 + ₱30 fee = ₱400) taken up to "in progress". */
    private function jobInProgress(string $method = 'gcash', bool $paid = false, string $time = '10:00'): Booking
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->windowCleaning->id,
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Six windows, ground floor and upstairs.',
            'payment_method' => $method,
        ])->assertCreated()->json('data.id');
        $booking = Booking::findOrFail($id);

        $this->provider('accept', $booking)->assertOk();
        if ($paid) {
            $this->pay($booking, "GC{$id}0001")->assertOk();
            $this->verify($booking->payment->id)->assertOk();
        }
        $this->provider('start', $booking)->assertOk();

        return $booking->refresh();
    }

    private function provider(string $action, Booking $booking, array $data = [])
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}", $data);
    }

    private function pay(Booking $booking, string $reference)
    {
        return $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/payment", ['reference_number' => $reference]);
    }

    private function verify(int $paymentId)
    {
        return $this->as('admin@demo.com')->postJson("/api/admin/payments/{$paymentId}/verify");
    }

    private function lowerPrice(Booking $booking, float $price): void
    {
        $this->provider('price-change', $booking, ['price' => $price, 'reason' => 'Fewer windows than expected.'])->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/price-change/respond", ['decision' => 'approve'])->assertOk();
    }

    private function markDone(Booking $booking): void
    {
        $this->addAfterPhoto($booking->id);
        $this->provider('complete', $booking)->assertOk();
    }

    private function finish(Booking $booking): void
    {
        $this->markDone($booking);
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertOk();
    }

    private function balance(): array
    {
        return $this->as('provider@demo.com')->getJson('/api/provider/earnings')->assertOk()->json('data.balance');
    }

    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->all();
    }

    private function resolve(Booking $booking, array $data)
    {
        $dispute = $booking->refresh()->dispute;

        return $this->as('admin@demo.com')->postJson("/api/admin/disputes/{$dispute->id}/resolve", $data);
    }

    private function report(Booking $booking): void
    {
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/report-problem", [
            'reason' => 'unfinished', 'details' => 'Two windows upstairs were skipped.',
        ])->assertOk();
    }

    public function test_price_lowered_after_an_ewallet_payment_is_refunded_once_the_job_is_done(): void
    {
        $booking = $this->jobInProgress('gcash', paid: true);

        $this->lowerPrice($booking, 270);
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.totalAmount', 300)
            ->assertJsonPath('data.payment.amount', 400) // what was paid stays as it was
            ->assertJsonPath('data.refundOnCompletion', 100)
            ->assertJsonCount(0, 'data.refunds');
        $this->assertSame(0, Refund::count(), 'Nothing is refunded while the job is still under way.');

        $this->finish($booking);
        $refund = Refund::sole();
        $this->assertSame('100.00', $refund->amount);
        $this->assertSame(Refund::SOURCE_PRICE_CHANGE, $refund->source);
        $this->assertStringContainsString('₱300.00', $refund->reason);

        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.refundOnCompletion', 0)
            ->assertJsonPath('data.refunds.0.amount', 100)
            ->assertJsonPath('data.refunds.0.stage', 'refund-due');
        foreach (['admin@demo.com', 'resident@demo.com', 'provider@demo.com'] as $email) {
            $this->assertContains('refund.due', $this->kinds($email), $email);
        }

        // The provider's share pays for it: 400 paid - 30 fee - 100 refunded.
        $this->assertSame(270, (int) $this->balance()['ewalletEarnings']);
        $this->assertSame(270, (int) $this->balance()['balance']);

        // Admins see it under refunds due and record it once sent.
        $this->as('admin@demo.com')->getJson('/api/admin/payments?tab=refunds')->assertJsonPath('meta.counts.refunds', 1);
        $this->as('admin@demo.com')->getJson('/api/admin/refunds')->assertOk()
            ->assertJsonPath('data.due.0.id', $refund->id)
            ->assertJsonPath('data.due.0.methodLabel', 'GCash')
            ->assertJsonPath('data.due.0.booking.reference', $booking->reference());
        $this->as('resident@demo.com')->postJson("/api/admin/refunds/{$refund->id}/send")->assertForbidden();
        $this->as('admin@demo.com')->postJson("/api/admin/refunds/{$refund->id}/send", ['reference' => ' RF-777 '])->assertOk()
            ->assertJsonPath('data.stage', 'refunded')
            ->assertJsonPath('data.refundReference', 'RF-777');
        $this->as('admin@demo.com')->postJson("/api/admin/refunds/{$refund->id}/send")->assertStatus(409);
        $this->assertContains('refund.sent', $this->kinds('resident@demo.com'));
        $this->as('admin@demo.com')->getJson('/api/admin/refunds')->assertJsonCount(0, 'data.due')->assertJsonPath('data.sent.0.id', $refund->id);
        $this->as('admin@demo.com')->getJson('/api/admin/payments?tab=refunds')->assertJsonPath('meta.counts.refunds', 0);

        // Reports count it as money sent back.
        $this->as('admin@demo.com')->getJson('/api/admin/reports?from=2026-12-01&to=2026-12-31')->assertOk()
            ->assertJsonPath('data.money.refunds.amount', 100);
        $csv = $this->as('admin@demo.com')->get('/api/admin/reports/payments.csv?from=2026-12-01&to=2026-12-31')->streamedContent();
        $this->assertStringContainsString('Partial refund: Price lowered after payment', $csv);
        $this->assertStringContainsString('RF-777', $csv);
    }

    public function test_cash_refund_is_charged_to_the_provider_who_kept_the_cash(): void
    {
        $booking = $this->jobInProgress('cash');
        $this->provider('payment/confirm-cash', $booking)->assertOk();

        $this->lowerPrice($booking, 300);
        $this->finish($booking);
        $this->assertSame('70.00', Refund::sole()->amount);

        $balance = $this->balance();
        $this->assertSame(400, (int) $balance['cashCollected']);
        $this->assertSame(30, (int) $balance['cashFees']);
        $this->assertSame(70, (int) $balance['cashRefunds']);
        $this->assertSame(300, (int) $balance['netEarnings']); // 400 - 30 fee - 70 refunded
        $this->assertSame(-100, (int) $balance['balance']);    // owes the fee and the refund LingkodHub sends
        $this->assertStringContainsString('kept the cash', User::firstWhere('email', 'provider@demo.com')
            ->notifications()->get()->firstWhere('data.kind', 'refund.due')->data['message']);
    }

    public function test_cancelling_a_job_paid_in_cash_charges_the_whole_refund_to_the_provider(): void
    {
        $booking = $this->jobInProgress('cash');
        $this->provider('payment/confirm-cash', $booking)->assertOk();

        $this->as('admin@demo.com')->postJson("/api/admin/bookings/{$booking->id}/cancel", ['reason' => 'Provider left the job half done.'])->assertOk();

        $this->assertSame(-400, (int) $this->balance()['balance']);
        $this->assertSame(400, (int) $this->balance()['cashRefunds']);
        $this->assertSame(0, (int) $this->balance()['netEarnings']);
    }

    public function test_admin_settles_a_report_by_taking_an_amount_off(): void
    {
        $booking = $this->jobInProgress('gcash', paid: true);
        $this->markDone($booking);
        $this->report($booking);

        $this->resolve($booking, ['outcome' => 'partial', 'notes' => 'Two windows were skipped.'])->assertJsonValidationErrors('amount');
        $this->resolve($booking, ['outcome' => 'partial', 'amount' => 370, 'notes' => 'Nothing was done.'])
            ->assertJsonValidationErrors(['amount' => 'less than the service price (₱370.00)']);
        $this->assertSame('disputed', $booking->refresh()->status);

        $this->resolve($booking, ['outcome' => 'partial', 'amount' => 120, 'notes' => 'Two windows were skipped.'])->assertOk()
            ->assertJsonPath('data.resolution', 'completed')
            ->assertJsonPath('data.priceReduction', 120)
            ->assertJsonPath('data.booking.totalAmount', 280)
            ->assertJsonPath('data.booking.refunds.0.amount', 120)
            ->assertJsonPath('data.booking.refunds.0.source', 'dispute')
            ->assertJsonPath('message', fn ($m) => str_contains($m, '₱120.00 taken off') && str_contains($m, 'Refunds due'));

        $booking->refresh();
        $this->assertSame('completed', $booking->status);
        $this->assertSame('280.00', $booking->total_amount);
        $this->assertSame('Two windows were skipped.', Refund::sole()->reason);
        $this->assertSame(250, (int) $this->balance()['ewalletEarnings']); // 400 paid - 30 fee - 120 refunded
        $this->assertContains('booking.resolved-completed', $this->kinds('resident@demo.com'));
        $this->assertContains('refund.due', $this->kinds('resident@demo.com'));
    }

    public function test_reduction_on_an_unpaid_job_just_lowers_what_is_owed(): void
    {
        $booking = $this->jobInProgress('cash');
        $this->markDone($booking);
        $this->report($booking);

        $this->resolve($booking, ['outcome' => 'partial', 'amount' => 100, 'notes' => 'One room was skipped.'])->assertOk()
            ->assertJsonPath('message', fn ($m) => ! str_contains($m, 'Refunds due'));

        $this->assertSame(0, Refund::count());
        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.totalAmount', 300)
            ->assertJsonPath('data.payment.amount', 300)
            ->assertJsonPath('data.payment.stage', 'cash-due');
    }

    public function test_payment_checked_after_the_job_is_done_refunds_a_lowered_price(): void
    {
        $booking = $this->jobInProgress('gcash');
        $this->pay($booking, 'GC55556666')->assertOk(); // sent, not checked yet
        $this->lowerPrice($booking, 320);
        $this->finish($booking);
        $this->assertSame(0, Refund::count(), 'Only money LingkodHub has confirmed is refunded.');

        $this->verify($booking->payment->id)->assertOk();
        $this->assertSame('50.00', Refund::sole()->amount);
        $this->assertSame(320, (int) $this->balance()['ewalletEarnings']); // 400 - 30 - 50
    }

    public function test_lowering_twice_only_refunds_the_final_difference(): void
    {
        $booking = $this->jobInProgress('gcash', paid: true);
        $this->lowerPrice($booking, 300);
        $this->lowerPrice($booking, 350);
        $this->finish($booking);

        $this->assertSame('20.00', Refund::sole()->amount); // 400 paid, final total 380
    }
}
