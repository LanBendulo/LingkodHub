<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The scheduled job: expiring requests, reminders, overdue notices and no-shows (php artisan bookings:sweep). */
class BookingSweepTest extends TestCase
{
    use RefreshDatabase;

    private ProviderService $leakRepair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning 370)
        $this->at('2026-12-14 08:00'); // Monday

        $this->leakRepair = ProviderService::query()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->whereHas('provider', fn ($q) => $q->where('business_name', 'Santos Home Services'))
            ->firstOrFail();
    }

    private function at(string $davaoTime): void
    {
        $this->travelTo(CarbonImmutable::parse($davaoTime, Booking::TIMEZONE));
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function book(string $date, string $time, string $method = 'cash'): Booking
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => $date,
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Kitchen sink is leaking.',
            'payment_method' => $method,
        ])->assertCreated()->json('data.id');

        return Booking::findOrFail($id);
    }

    private function provider(string $action, Booking $booking)
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}");
    }

    private function sweep(): void
    {
        $this->artisan('bookings:sweep')->assertSuccessful();
    }

    /** Notification kinds for $email, oldest first. */
    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->reverse()->values()->all();
    }

    private function times(string $email, string $kind): int
    {
        return count(array_keys($this->kinds($email), $kind, true));
    }

    public function test_unanswered_requests_get_a_reminder_then_expire(): void
    {
        $booking = $this->book('2026-12-14', '15:00');

        $this->sweep(); // just requested: the provider was only now told about it
        $this->assertSame(0, $this->times('provider@demo.com', 'booking.response-reminder'));

        $this->at('2026-12-14 09:30');
        $this->sweep();
        $this->sweep(); // only once
        $this->assertSame(1, $this->times('provider@demo.com', 'booking.response-reminder'));
        $this->assertSame('pending', $booking->fresh()->status);

        $this->at('2026-12-14 14:59');
        $this->sweep();
        $this->assertSame('pending', $booking->fresh()->status);

        $this->at('2026-12-14 15:00');
        $this->sweep();
        $booking->refresh();
        $this->assertSame('expired', $booking->status);
        $this->assertSame(Payment::FAILED, $booking->payment->status);
        $this->assertContains('booking.expired', $this->kinds('provider@demo.com'));
        $this->assertContains('booking.expired', $this->kinds('resident@demo.com'));

        // Too late to accept, and nobody can act on it any more.
        $this->provider('accept', $booking)->assertStatus(409);
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.history.1.status', 'expired')
            ->assertJsonPath('data.history.1.by', 'system')
            ->assertJsonPath('data.can.cancel', false);
        $this->as('resident@demo.com')->getJson('/api/bookings?status=expired')->assertJsonPath('meta.counts.expired', 1);
    }

    public function test_a_request_past_its_time_cannot_be_accepted(): void
    {
        $booking = $this->book('2026-12-14', '09:00');
        $this->at('2026-12-14 09:01');
        $this->provider('accept', $booking)->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'has passed'));
    }

    public function test_reminders_overdue_notice_and_no_show_with_refund(): void
    {
        $this->as('admin@demo.com')->putJson('/api/admin/settings/payments', [
            'platform_fee' => 0, 'gcash_account_name' => 'LingkodHub Davao', 'gcash_number' => '09171234567',
        ])->assertOk();

        $paid = $this->book('2026-12-15', '10:00', 'gcash');
        $this->provider('accept', $paid)->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$paid->id}/payment", ['reference_number' => 'GC12345678'])->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$paid->payment->id}/verify")->assertOk();

        $started = $this->book('2026-12-15', '13:00');
        $this->provider('accept', $started)->assertOk();

        // More than a day ahead: no reminder yet.
        $this->at('2026-12-14 09:30');
        $this->sweep();
        $this->assertSame(0, $this->times('resident@demo.com', 'booking.reminder'));

        // Within a day: one reminder each, to both people.
        $this->at('2026-12-14 13:00');
        $this->sweep();
        $this->sweep();
        $this->assertSame(2, $this->times('resident@demo.com', 'booking.reminder'));
        $this->assertSame(2, $this->times('provider@demo.com', 'booking.reminder'));

        // Half an hour late is not overdue yet; an hour late is.
        $this->at('2026-12-15 10:30');
        $this->sweep();
        $this->assertSame(0, $this->times('provider@demo.com', 'booking.overdue'));
        $this->at('2026-12-15 11:00');
        $this->sweep();
        $this->assertSame(1, $this->times('provider@demo.com', 'booking.overdue'));
        $this->assertSame(1, $this->times('resident@demo.com', 'booking.overdue'));

        $this->at('2026-12-15 13:05');
        $this->provider('start', $started)->assertOk();

        // A day after the appointment the unstarted job is closed; the started one is left alone.
        $this->at('2026-12-16 09:59');
        $this->sweep();
        $this->assertSame('confirmed', $paid->fresh()->status);

        $this->at('2026-12-16 14:00');
        $this->sweep();
        $this->sweep();
        $this->assertSame('no-show', $paid->fresh()->status);
        $this->assertSame('in-progress', $started->fresh()->status);
        $this->assertSame(1, $this->times('resident@demo.com', 'booking.no-show'));
        $this->assertSame(1, $this->times('provider@demo.com', 'booking.no-show'));
        $this->assertSame(1, $this->times('provider@demo.com', 'booking.overdue')); // the started job was never nagged

        // The e-wallet payment is now owed back, and the admin was told.
        $this->assertSame(Payment::STAGE_REFUND_DUE, $paid->fresh()->payment->stage($paid->fresh()));
        $this->assertContains('payment.refund-due', $this->kinds('admin@demo.com'));
        $this->as('admin@demo.com')->getJson('/api/admin/payments?tab=refunds')->assertJsonPath('meta.counts.refunds', 1);

        // The time slot is free again.
        $this->assertFalse(Booking::query()->whereKey($paid->id)->whereIn('status', Booking::BUSY_STATUSES)->exists());
    }
}
