<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

/** The resident confirms the job (or reports a problem an admin resolves); admins can cancel active bookings. */
class BookingCompletionTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $leakRepair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning 370)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->leakRepair = ProviderService::query()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->whereHas('provider', fn ($q) => $q->where('business_name', 'Santos Home Services'))
            ->firstOrFail();

        $this->as('admin@demo.com')->putJson('/api/admin/settings/payments', [
            'platform_fee' => 0, 'gcash_account_name' => 'LingkodHub Davao', 'gcash_number' => '09171234567',
        ])->assertOk();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function book(string $method = 'cash', string $time = '10:00'): Booking
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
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

    private function provider(string $action, Booking $booking)
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}");
    }

    /** A GCash booking the admin has verified, taken up to "marked done". */
    private function paidJobMarkedDone(string $time = '10:00'): Booking
    {
        $booking = $this->book('gcash', $time);
        $this->provider('accept', $booking)->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/payment", ['reference_number' => "GC{$booking->id}2345678"])->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$booking->payment->id}/verify")->assertOk();
        $this->provider('start', $booking)->assertOk();
        $this->addAfterPhoto($booking->id);
        $this->provider('complete', $booking)->assertOk();

        return $booking->refresh();
    }

    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->all();
    }

    private function balance(): float
    {
        return (float) $this->as('provider@demo.com')->getJson('/api/provider/earnings')->json('data.balance.balance');
    }

    public function test_changing_the_auto_confirm_rule_keeps_deadlines_already_given(): void
    {
        $waiting = $this->paidJobMarkedDone('10:00');
        $next = $this->book('cash', '15:00');
        $this->provider('accept', $next)->assertOk();
        $this->provider('start', $next)->assertOk();
        $this->addAfterPhoto($next->id);

        $this->as('admin@demo.com')->putJson('/api/admin/settings/booking-rules', [
            'late_cancel_hours' => 24, 'confirm_within_hours' => 12, 'provider_signups_open' => true,
        ])->assertOk();
        $this->as('resident@demo.com')->getJson("/api/bookings/{$waiting->id}")
            ->assertJsonPath('data.autoConfirmAt', now()->addHours(48)->toIso8601String())
            ->assertJsonPath('data.rules.confirmWithinHours', 12);

        // Jobs marked done from now on get the new time.
        $this->provider('complete', $next)->assertOk()->assertJsonPath('message', 'Marked as done. The resident has 12 hours to confirm it.');
        $this->assertSame(now()->addHours(12)->toIso8601String(), $next->fresh()->autoConfirmAt()->toIso8601String());

        $this->travel(13)->hours();
        $this->artisan('bookings:sweep')->assertSuccessful();
        $this->assertSame('completed', $next->fresh()->status);
        $this->assertSame('Confirmed automatically: the resident did not answer within 12 hours.',
            $next->fresh()->history()->where('status', 'completed')->value('remarks'));
        $this->assertSame('for-confirmation', $waiting->fresh()->status);
    }

    public function test_marked_done_waits_for_the_resident_and_then_is_confirmed_automatically(): void
    {
        $booking = $this->paidJobMarkedDone();
        $this->assertSame('for-confirmation', $booking->status);
        $this->assertContains('booking.completed', $this->kinds('resident@demo.com'));
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.autoConfirmAt', now()->addHours(48)->toIso8601String());

        // The time slot is free once the provider is done, but nothing is earned yet.
        $this->assertNotContains($booking->status, Booking::BUSY_STATUSES);
        $this->assertSame(0.0, $this->balance());

        $this->travel(47)->hours();
        $this->artisan('bookings:sweep')->assertSuccessful();
        $this->assertSame('for-confirmation', $booking->fresh()->status);

        $this->travel(1)->hours();
        $this->artisan('bookings:sweep')->assertSuccessful();
        $this->assertSame('completed', $booking->fresh()->status);
        $this->assertContains('booking.auto-confirmed', $this->kinds('resident@demo.com'));
        $this->assertContains('booking.auto-confirmed', $this->kinds('provider@demo.com'));
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.history.4.by', 'system')
            ->assertJsonPath('data.can.review', true);
        $this->assertSame(370.0, $this->balance());
    }

    public function test_reporting_a_problem_and_an_admin_cancelling_the_job(): void
    {
        $booking = $this->paidJobMarkedDone();
        $this->as('provider@demo.com')->postJson("/api/bookings/{$booking->id}/messages", ['body' => 'All fixed, sir!'])->assertCreated();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/messages", ['body' => 'It is still leaking.'])->assertCreated();

        $report = fn (array $data) => $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/report-problem", $data);
        $report([])->assertJsonValidationErrors(['reason', 'details']);
        $report(['reason' => 'aliens', 'details' => 'short'])->assertJsonValidationErrors(['reason', 'details']);
        $report(['reason' => 'unfinished', 'details' => 'The sink still leaks under the basin.'])->assertOk()
            ->assertJsonPath('data.status', 'disputed')
            ->assertJsonPath('data.dispute.reasonLabel', 'The job is unfinished')
            ->assertJsonPath('data.dispute.status', 'open')
            ->assertJsonPath('data.can.confirm', false);
        $report(['reason' => 'other', 'details' => 'Reporting again for good measure.'])->assertStatus(409);
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertStatus(409);

        $this->assertContains('booking.disputed', $this->kinds('provider@demo.com'));
        $this->assertContains('dispute.opened', $this->kinds('admin@demo.com'));
        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")
            ->assertJsonPath('data.dispute.details', 'The sink still leaks under the basin.');
        $this->assertSame(0.0, $this->balance());

        // The admin sees the report and the chat.
        $this->as('resident@demo.com')->getJson('/api/admin/disputes')->assertForbidden();
        $list = $this->as('admin@demo.com')->getJson('/api/admin/disputes')->assertOk()
            ->assertJsonPath('meta.counts', ['open' => 1, 'resolved' => 0])
            ->assertJsonPath('data.0.booking.reference', $booking->reference())
            ->assertJsonPath('data.0.booking.payment.stage', 'paid')
            ->assertJsonPath('data.0.resident.email', 'resident@demo.com');
        $disputeId = $list->json('data.0.id');
        $this->as('admin@demo.com')->getJson('/api/admin/disputes?q=santos')->assertJsonCount(1, 'data');
        $this->as('admin@demo.com')->getJson('/api/admin/disputes?q=nobody')->assertJsonCount(0, 'data');
        $this->as('admin@demo.com')->getJson("/api/admin/disputes/{$disputeId}/messages")->assertOk()
            ->assertJsonPath('data.*.from', ['provider', 'resident'])
            ->assertJsonPath('data.1.body', 'It is still leaking.');

        $resolve = fn (array $data) => $this->as('admin@demo.com')->postJson("/api/admin/disputes/{$disputeId}/resolve", $data);
        $resolve(['outcome' => 'refunded'])->assertJsonValidationErrors(['outcome', 'notes']);
        $resolve(['outcome' => 'cancelled', 'notes' => 'Photos show the leak was not fixed.'])->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.resolution', 'cancelled')
            ->assertJsonPath('data.booking.status', 'cancelled')
            ->assertJsonPath('data.booking.payment.stage', 'refund-due')
            ->assertJsonPath('data.resolvedBy', fn ($name) => $name !== null);
        $resolve(['outcome' => 'completed', 'notes' => 'Changed my mind.'])->assertStatus(409);

        $this->assertContains('booking.resolved-cancelled', $this->kinds('resident@demo.com'));
        $this->assertContains('booking.resolved-cancelled', $this->kinds('provider@demo.com'));
        $this->assertContains('payment.refund-due', $this->kinds('admin@demo.com'));
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.cancelReason', 'Photos show the leak was not fixed.')
            ->assertJsonPath('data.dispute.resolution', 'cancelled')
            ->assertJsonPath('data.can.review', false);
        $this->assertSame(0.0, $this->balance());
        $this->as('admin@demo.com')->getJson('/api/admin/disputes?tab=resolved')->assertJsonCount(1, 'data');
    }

    public function test_an_admin_can_side_with_the_provider(): void
    {
        $booking = $this->paidJobMarkedDone();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/report-problem", [
            'reason' => 'overcharged', 'details' => 'Asked me for an extra 200 for parts.',
        ])->assertOk();

        $disputeId = $booking->dispute()->value('id');
        $this->as('admin@demo.com')->postJson("/api/admin/disputes/{$disputeId}/resolve", [
            'outcome' => 'completed', 'notes' => 'The extra was for parts the resident agreed to in chat.',
        ])->assertOk()->assertJsonPath('data.booking.status', 'completed');

        $this->assertSame(370.0, $this->balance());
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/review", ['rating' => 3, 'review' => 'Okay.'])->assertCreated();
    }

    public function test_admin_cancels_an_active_booking(): void
    {
        $booking = $this->book('gcash');
        $this->provider('accept', $booking)->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/payment", ['reference_number' => 'GC99999999'])->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$booking->payment->id}/verify")->assertOk();

        $cancel = fn (Booking $b, array $data) => $this->as('admin@demo.com')->postJson("/api/admin/bookings/{$b->id}/cancel", $data);
        $cancel($booking, [])->assertJsonValidationErrors(['reason' => 'Both the resident and the provider will see it']);
        $cancel($booking, ['reason' => 'The provider account is under review.'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelReason', 'The provider account is under review.')
            ->assertJsonPath('data.payment.stage', 'refund-due')
            ->assertJsonPath('data.history.2.by', 'admin')
            ->assertJsonPath('data.can.cancel', false);
        $this->assertContains('booking.cancelled-by-admin', $this->kinds('resident@demo.com'));
        $this->assertContains('booking.cancelled-by-admin', $this->kinds('provider@demo.com'));
        $this->assertContains('payment.refund-due', $this->kinds('admin@demo.com'));
        $cancel($booking, ['reason' => 'Again.'])->assertStatus(409);

        // Finished jobs and open reports can't be cancelled this way.
        $done = $this->paidJobMarkedDone('13:00');
        $this->as('resident@demo.com')->postJson("/api/bookings/{$done->id}/confirm")->assertOk();
        $cancel($done, ['reason' => 'Too late.'])->assertStatus(409);
        $this->assertSame(Payment::PAID, $done->payment->fresh()->status);
    }
}
