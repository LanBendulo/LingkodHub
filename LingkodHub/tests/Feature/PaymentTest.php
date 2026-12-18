<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ResidentProfile;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

class PaymentTest extends TestCase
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
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->firstOrFail();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function configure(): void
    {
        $this->as('admin@demo.com')->putJson('/api/admin/settings/payments', [
            'platform_fee' => 30,
            'gcash_account_name' => 'LingkodHub Davao',
            'gcash_number' => '09171234567',
        ])->assertOk();
    }

    private function book(string $method, string $time = '10:00', string $resident = 'resident@demo.com'): Booking
    {
        $id = $this->as($resident)->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Kitchen sink is leaking.',
            'payment_method' => $method,
        ])->assertCreated()->json('data.id');

        return Booking::findOrFail($id);
    }

    private function provider(string $action, Booking $booking, array $data = [])
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}", $data);
    }

    private function pay(Booking $booking, string $reference, string $resident = 'resident@demo.com')
    {
        return $this->as($resident)->postJson("/api/bookings/{$booking->id}/payment", ['reference_number' => $reference]);
    }

    private function notificationKinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->all();
    }

    public function test_admin_sets_the_fee_and_accounts_and_only_configured_wallets_can_be_chosen(): void
    {
        // Nothing set yet: no fee, cash only.
        $this->as('resident@demo.com')->getJson('/api/payment-options')->assertOk()
            ->assertJsonPath('data.platformFee', 0)
            ->assertJsonPath('data.methods.*.enabled', [true, false, false]);
        $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id, 'booking_date' => '2026-12-14', 'booking_time' => '10:00',
            'address' => '12 Rizal St', 'barangay' => 'Buhangin Proper', 'notes' => 'Leak.', 'payment_method' => 'gcash',
        ])->assertJsonValidationErrors(['payment_method' => 'not available']);

        $settings = fn (array $data) => $this->as('admin@demo.com')->putJson('/api/admin/settings/payments', $data);
        $settings(['platform_fee' => -1])->assertJsonValidationErrors('platform_fee');
        $settings(['platform_fee' => 30, 'gcash_number' => '0917'])->assertJsonValidationErrors(['gcash_number', 'gcash_account_name']);
        $this->as('resident@demo.com')->getJson('/api/admin/settings/payments')->assertForbidden();

        $this->configure();
        $this->as('admin@demo.com')->getJson('/api/admin/settings/payments')->assertOk()
            ->assertJsonPath('data.platformFee', 30)
            ->assertJsonPath('data.methods.1.accountNumber', '09171234567');
        $this->as('resident@demo.com')->getJson('/api/payment-options')
            ->assertJsonPath('data.methods.*.enabled', [true, true, false]);

        $booking = $this->book('gcash');
        $this->assertSame('400.00', $booking->total_amount); // 370 + 30 fee
    }

    public function test_e_wallet_payment_is_sent_checked_by_an_admin_and_paid_out_to_the_provider(): void
    {
        $this->configure();
        $booking = $this->book('gcash');

        // Can't pay before the provider accepts.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.payment.stage', 'awaiting-payment')
            ->assertJsonPath('data.can.pay', false);
        $this->pay($booking, 'GC1234567')->assertStatus(409);

        $this->provider('accept', $booking)->assertOk();
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.can.pay', true)
            ->assertJsonPath('data.payment.amount', 400)
            ->assertJsonPath('data.payment.payTo', ['accountName' => 'LingkodHub Davao', 'accountNumber' => '09171234567']);

        // Only the booking's resident can pay; reference must look like one.
        $this->createResident('ana@example.com');
        $this->pay($booking, 'GC1234567', 'ana@example.com')->assertNotFound();
        $this->pay($booking, '12')->assertJsonValidationErrors('reference_number');

        $this->pay($booking, 'gc 123 4567')->assertOk()
            ->assertJsonPath('data.payment.stage', 'for-verification')
            ->assertJsonPath('data.payment.referenceNumber', 'GC1234567')
            ->assertJsonPath('data.can.pay', false);
        $this->pay($booking, 'GC7654321')->assertStatus(409);
        $this->assertSame(['payment.submitted'], array_slice($this->notificationKinds('admin@demo.com'), 0, 1));

        // Admin can't find it: the resident tries again.
        $payment = $booking->payment;
        $this->as('admin@demo.com')->getJson('/api/admin/payments?tab=verify')->assertOk()
            ->assertJsonPath('meta.counts.verify', 1)
            ->assertJsonPath('data.0.referenceNumber', 'GC1234567');
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$payment->id}/reject")->assertJsonValidationErrors('reason');
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$payment->id}/reject", ['reason' => 'Not found in our GCash history.'])->assertOk();
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.payment.stage', 'awaiting-payment')
            ->assertJsonPath('data.payment.remarks', 'Reference GC1234567: Not found in our GCash history.')
            ->assertJsonPath('data.can.pay', true);
        $this->assertContains('payment.rejected', $this->notificationKinds('resident@demo.com'));

        // A reference used on another payment is refused.
        $other = $this->book('gcash', '14:00');
        $this->provider('accept', $other)->assertOk();
        $this->pay($other, 'GC5550001')->assertOk();
        $this->pay($booking, 'GC5550001')->assertJsonValidationErrors(['reference_number' => 'already been used']);

        $this->pay($booking, 'GC5550002')->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$payment->id}/verify")->assertOk()
            ->assertJsonPath('data.stage', 'paid')
            ->assertJsonPath('data.confirmedBy.role', 'admin');
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$payment->id}/verify")->assertStatus(409);
        $this->assertContains('payment.verified', $this->notificationKinds('resident@demo.com'));
        $this->assertContains('payment.received', $this->notificationKinds('provider@demo.com'));
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.payment.stage', 'paid')
            ->assertJsonPath('data.can.receipt', true);

        // Earnings count once the job is completed.
        $earnings = fn () => $this->as('provider@demo.com')->getJson('/api/provider/earnings')->assertOk();
        $earnings()->assertJsonPath('data.balance.balance', 0);
        $this->provider('start', $booking)->assertOk();
        $this->addAfterPhoto($booking->id);
        $this->provider('complete', $booking)->assertOk();
        $earnings()->assertJsonPath('data.balance.balance', 0)  // not until the resident confirms
            ->assertJsonPath('data.jobs.0.status', 'for-confirmation');
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertOk();
        $earnings()->assertJsonPath('data.balance.ewalletEarnings', 370)
            ->assertJsonPath('data.balance.balance', 370)
            ->assertJsonPath('data.jobs.0.paymentStage', 'paid');

        // Payouts can't be more than is owed.
        $settle = fn (array $data) => $this->as('admin@demo.com')->postJson("/api/admin/providers/{$this->santos->id}/settlements", $data);
        $settle(['direction' => 'payout', 'amount' => 500, 'method' => 'gcash'])->assertJsonValidationErrors('amount');
        $settle(['direction' => 'remittance', 'amount' => 10, 'method' => 'gcash'])
            ->assertJsonValidationErrors(['amount' => 'does not owe']);
        $settle(['direction' => 'payout', 'amount' => 370, 'method' => 'gcash', 'reference' => 'PO-1'])->assertCreated()
            ->assertJsonPath('balance.balance', 0);
        $earnings()->assertJsonPath('data.balance.payouts', 370)->assertJsonPath('data.settlements.0.reference', 'PO-1');
        $this->assertContains('settlement.payout', $this->notificationKinds('provider@demo.com'));
        $this->as('admin@demo.com')->getJson('/api/admin/settlements')->assertOk()
            ->assertJsonPath('data.providers.0.balance', 0)
            ->assertJsonPath('data.recent.0.amount', 370);
    }

    public function test_cash_is_confirmed_by_the_provider_and_the_fee_is_owed_to_lingkodhub(): void
    {
        $this->configure();
        $booking = $this->book('cash');
        $this->provider('accept', $booking)->assertOk();

        $this->pay($booking, 'GC1234567')->assertStatus(409); // cash isn't paid through LingkodHub
        $this->provider('payment/confirm-cash', $booking)->assertStatus(409)
            ->assertJsonPath('message', 'You can confirm the cash payment once the job has started.');

        $this->provider('start', $booking)->assertOk()->assertJsonPath('data.can.confirmCash', true);
        $this->addAfterPhoto($booking->id);
        $this->provider('complete', $booking)->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertOk();
        $this->as('provider@demo.com')->getJson('/api/provider/earnings')
            ->assertJsonPath('data.balance.cashFees', 30)
            ->assertJsonPath('data.balance.balance', -30);

        $this->provider('payment/confirm-cash', $booking)->assertOk()
            ->assertJsonPath('data.payment.stage', 'paid')
            ->assertJsonPath('data.can.confirmCash', false)
            ->assertJsonPath('data.can.receipt', true);
        $this->provider('payment/confirm-cash', $booking)->assertStatus(409);
        $this->assertContains('payment.cash-confirmed', $this->notificationKinds('resident@demo.com'));

        $this->as('admin@demo.com')->postJson("/api/admin/providers/{$this->santos->id}/settlements",
            ['direction' => 'remittance', 'amount' => 30, 'method' => 'cash'])->assertCreated()
            ->assertJsonPath('balance.balance', 0)
            ->assertJsonPath('balance.netEarnings', 370);
    }

    public function test_cancelled_bookings_close_unpaid_payments_and_paid_ones_are_refunded(): void
    {
        $this->configure();

        // Unpaid: closed.
        $unpaid = $this->book('gcash');
        $this->as('resident@demo.com')->postJson("/api/bookings/{$unpaid->id}/cancel")->assertOk()
            ->assertJsonPath('data.payment.stage', 'failed');

        // Sent but not checked yet: stays for the admin; rejecting it closes it.
        $sent = $this->book('gcash', '11:00');
        $this->provider('accept', $sent)->assertOk();
        $this->pay($sent, 'GC1110001')->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$sent->id}/cancel", ['reason' => 'Something came up at home.'])->assertOk()
            ->assertJsonPath('data.payment.stage', 'for-verification');
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$sent->payment->id}/reject", ['reason' => 'Not received.'])->assertOk()
            ->assertJsonPath('data.stage', 'failed');

        // Paid, then the provider cancels: refund due.
        $paid = $this->book('gcash', '13:00');
        $this->provider('accept', $paid)->assertOk();
        $this->pay($paid, 'GC1310001')->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$paid->payment->id}/verify")->assertOk();
        $this->provider('cancel', $paid, ['reason' => 'Truck broke down.'])->assertOk()
            ->assertJsonPath('data.payment.stage', 'refund-due');
        $this->assertContains('payment.refund-due', $this->notificationKinds('admin@demo.com'));

        $this->as('admin@demo.com')->getJson('/api/admin/payments?tab=refunds')->assertOk()
            ->assertJsonPath('meta.counts.refunds', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking.status', 'cancelled');
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$unpaid->payment->id}/refund")->assertStatus(409);
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$paid->payment->id}/refund", ['reference' => 'RF-778'])->assertOk()
            ->assertJsonPath('data.stage', 'refunded')
            ->assertJsonPath('data.refundReference', 'RF-778');
        $this->assertContains('payment.refunded', $this->notificationKinds('resident@demo.com'));
        $this->assertSame(Payment::REFUNDED, $paid->payment->fresh()->status);

        // Refunded jobs never count towards the provider's earnings.
        $this->as('provider@demo.com')->getJson('/api/provider/earnings')->assertJsonPath('data.balance.balance', 0);
        $this->as('provider@demo.com')->getJson('/api/admin/payments')->assertForbidden();
    }

    private function createResident(string $email): User
    {
        $user = User::create([
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $email, 'password' => Hash::make('secret123'),
            'phone' => '09171112222', 'role' => 'resident', 'status' => 'active',
        ]);
        ResidentProfile::create(['user_id' => $user->id, 'barangay_id' => Barangay::first()->id, 'address' => '1 St', 'city' => 'Davao City', 'province' => 'Davao del Sur', 'postal_code' => '8000']);

        return $user;
    }
}
