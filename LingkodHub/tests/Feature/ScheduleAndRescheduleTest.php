<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingReschedule;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\User;
use App\Services\BookingSweeper;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Working hours and service areas (enforced when booking), rescheduling (direct before the
 * provider accepts, ask-and-answer after) and the late-cancellation policy.
 *
 * "Now" is Monday 2026-12-14 08:00 in Davao City.
 */
class ScheduleAndRescheduleTest extends TestCase
{
    use RefreshDatabase;

    private ProviderService $leakRepair;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Buhangin Proper only)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
        $this->leakRepair = $this->santos->providerServices()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))->firstOrFail();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function book(string $date, string $time, string $barangay = 'Buhangin Proper')
    {
        return $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => $date,
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => $barangay,
            'notes' => 'Kitchen sink is leaking.',
            'payment_method' => 'cash',
        ]);
    }

    private function booked(string $date, string $time): Booking
    {
        return Booking::findOrFail($this->book($date, $time)->assertCreated()->json('data.id'));
    }

    private function provider(string $action, Booking $booking, array $data = [])
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}", $data);
    }

    private function resident(string $action, Booking $booking, array $data = [])
    {
        return $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/{$action}", $data);
    }

    /** Mon–Fri 08:00–17:00, Saturday 09:00–12:00, Sunday off; serves Buhangin Proper and Tigatto. */
    private function setHours(): void
    {
        $weekdays = collect(range(1, 5))->map(fn ($day) => ['day' => $day, 'start' => '08:00', 'end' => '17:00']);
        $this->as('provider@demo.com')->putJson('/api/provider/schedule', [
            'hours' => [...$weekdays, ['day' => 6, 'start' => '09:00', 'end' => '12:00']],
            'service_areas' => ['Buhangin Proper', 'Tigatto'],
        ])->assertOk();
    }

    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->pluck('data')->map(fn ($d) => $d['kind'])->all();
    }

    public function test_provider_sets_working_hours_and_service_areas(): void
    {
        // Validation
        $this->as('provider@demo.com')->putJson('/api/provider/schedule', [
            'hours' => [
                ['day' => 1, 'start' => '05:00', 'end' => '12:00'],
                ['day' => 1, 'start' => '13:00', 'end' => '22:00'],
            ],
            'service_areas' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors(['hours.0.start', 'hours.1.day', 'hours.1.end', 'service_areas']);
        $this->as('provider@demo.com')->putJson('/api/provider/schedule', [
            'hours' => [['day' => 2, 'start' => '15:00', 'end' => '09:00']],
            'service_areas' => ['Nowhere Town'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['service_areas.0']);
        $this->as('provider@demo.com')->putJson('/api/provider/schedule', [
            'hours' => [['day' => 2, 'start' => '15:00', 'end' => '09:00']],
            'service_areas' => ['Tigatto'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['hours.0.end']);

        // No hours yet: any time from 6:00 AM to 8:00 PM.
        $this->as('provider@demo.com')->getJson('/api/provider/schedule')->assertOk()
            ->assertJsonPath('data.hours', [])
            ->assertJsonPath('data.serviceAreas', ['Buhangin Proper']);
        $slots = $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-15")->assertOk()->json('data');
        $this->assertFalse($slots['hasHours']);
        $this->assertSame('06:00', $slots['slots'][0]['time']);
        $this->assertSame('20:00', end($slots['slots'])['time']);

        $this->setHours();
        $this->as('provider@demo.com')->getJson('/api/provider/schedule')->assertOk()
            ->assertJsonCount(6, 'data.hours')
            ->assertJsonPath('data.hours.5', ['day' => 6, 'start' => '09:00', 'end' => '12:00'])
            ->assertJsonPath('data.serviceAreas', ['Buhangin Proper', 'Tigatto']);
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")
            ->assertJsonPath('data.serviceAreas', ['Buhangin Proper', 'Tigatto'])
            ->assertJsonCount(6, 'data.availability');

        // Today (Monday): 08:00 has just passed; 08:00–16:00 offered. Window Cleaning takes up to 2 hours, and
        // 30 minutes are kept free to travel between jobs: once a 10:00 job is accepted, it blocks 10:00–12:30,
        // so another 2-hour job can't start from 9:00 to 12:00, nor at 16:00 (it would end after 17:00).
        $first = $this->booked('2026-12-14', '10:00');
        $this->assertSame(120, $first->duration_minutes);
        $this->provider('accept', $first)->assertOk();
        $url = "/api/providers/{$this->santos->id}/slots?date=2026-12-14&service={$this->leakRepair->id}";
        $today = collect($this->as('resident@demo.com')->getJson($url)->assertJsonPath('data.minutes', 120)->json('data.slots'))
            ->mapWithKeys(fn ($slot) => [$slot['time'] => $slot['reason'] ?? 'free']);
        $this->assertSame([
            '08:00' => 'past', '09:00' => 'booked', '10:00' => 'booked', '11:00' => 'booked', '12:00' => 'booked',
            '13:00' => 'free', '14:00' => 'free', '15:00' => 'free', '16:00' => 'too-long',
        ], $today->all());
        // Without ?service= a 1-hour job is assumed: 13:00 is free, 16:00 too.
        $short = collect($this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-14")->json('data.slots'))
            ->keyBy('time');
        $this->assertSame('booked', $short['09:00']['reason']); // 9:00 + 1 h + 30 min of travel runs into 10:00
        $this->assertTrue($short['16:00']['available']);
        // ?booking= keeps that booking's own time free (for rescheduling it).
        $this->assertTrue(collect($this->as('provider@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-14&booking={$first->id}")->json('data.slots'))
            ->firstWhere('time', '10:00')['available']);
        // Sunday off.
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-20")
            ->assertJsonPath('data.dayOff', true)->assertJsonPath('data.slots', []);

        // Booking rules
        $this->book('2026-12-15', '18:00')->assertUnprocessable()->assertJsonValidationErrors('booking_time');
        $this->book('2026-12-20', '10:00')->assertUnprocessable()->assertJsonValidationErrors('booking_time');
        $this->book('2026-12-19', '12:00')->assertUnprocessable()->assertJsonValidationErrors('booking_time'); // the shift ends at 12
        $this->book('2026-12-19', '11:00', 'Tigatto')->assertUnprocessable() // a 2-hour job would end at 13:00
            ->assertJsonValidationErrors(['booking_time' => 'can take up to 2 hours, so it would run past the provider\'s working hours']);
        $this->book('2026-12-14', '13:00')->assertCreated(); // ends 15:00: fine, after the 10:00 job and its travel time
        $this->book('2026-12-15', '10:00', 'Talomo Proper')->assertUnprocessable()
            ->assertJsonPath('errors.barangay.0', 'Santos Home Services does not serve Talomo Proper. Please choose a provider who covers your barangay.');
        $this->book('2026-12-19', '10:00', 'Tigatto')->assertCreated();
    }

    public function test_resident_changes_a_request_before_it_is_accepted(): void
    {
        $this->setHours();
        $booking = $this->booked('2026-12-15', '10:00');
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.can.reschedule', true);

        $this->resident('reschedule', $booking, ['date' => '2026-12-15', 'time' => '10:00'])
            ->assertUnprocessable()->assertJsonPath('errors.time.0', 'This is already the booked date and time.');
        $this->resident('reschedule', $booking, ['date' => '2026-12-16', 'time' => '19:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('time');
        $this->resident('reschedule', $booking, ['date' => '2026-12-13', 'time' => '10:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('time');

        $this->resident('reschedule', $booking, ['date' => '2026-12-16', 'time' => '14:00', 'reason' => 'I will be at work on Tuesday.'])
            ->assertOk()
            ->assertJsonPath('message', 'Date and time changed. The provider has been told.')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.date', '2026-12-16')
            ->assertJsonPath('data.time', '14:00')
            ->assertJsonPath('data.reschedules.0.status', 'changed')
            ->assertJsonPath('data.reschedules.0.previousDate', '2026-12-15');
        $this->assertContains('booking.rescheduled', $this->kinds('provider@demo.com'));

        // A second request for the same service at that time is refused.
        $other = $this->booked('2026-12-17', '09:00');
        $this->resident('reschedule', $other, ['date' => '2026-12-16', 'time' => '14:00'])
            ->assertUnprocessable()->assertJsonPath('errors.time.0', 'You already have a booking for this service at this time.');
    }

    public function test_accepted_job_is_moved_when_the_other_side_agrees(): void
    {
        $this->setHours();
        $booking = $this->booked('2026-12-15', '10:00');
        $this->provider('accept', $booking)->assertOk();
        Booking::whereKey($booking->id)->toBase()->update(['reminder_sent_at' => now()]);

        // Resident asks: must be inside working hours.
        $this->resident('reschedule', $booking, ['date' => '2026-12-16', 'time' => '18:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('time');
        $this->resident('reschedule', $booking, ['date' => '2026-12-16', 'time' => '15:00', 'reason' => 'Visitors on Tuesday.'])
            ->assertOk()
            ->assertJsonPath('message', 'New time sent. The provider will accept or decline it.')
            ->assertJsonPath('data.date', '2026-12-15') // unchanged until accepted
            ->assertJsonPath('data.can.reschedule', false)
            ->assertJsonPath('data.can.withdrawReschedule', true)
            ->assertJsonPath('data.can.respondToReschedule', false);
        $this->assertContains('booking.reschedule-requested', $this->kinds('provider@demo.com'));
        // One open request at a time, from either side.
        $this->resident('reschedule', $booking, ['date' => '2026-12-17', 'time' => '15:00'])->assertStatus(409);
        $this->provider('reschedule', $booking, ['date' => '2026-12-17', 'time' => '15:00'])->assertStatus(409);
        // The asker can't answer their own request.
        $this->resident('reschedule/respond', $booking, ['decision' => 'accept'])->assertStatus(409);

        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")
            ->assertJsonPath('data.can.respondToReschedule', true)
            ->assertJsonPath('data.can.reschedule', false);
        $this->provider('reschedule/respond', $booking, ['decision' => 'accept', 'note' => 'See you then.'])->assertOk()
            ->assertJsonPath('data.date', '2026-12-16')
            ->assertJsonPath('data.time', '15:00')
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.reschedules.0.status', 'accepted')
            ->assertJsonPath('data.reschedules.0.responseNote', 'See you then.');
        $this->assertNull($booking->refresh()->reminder_sent_at, 'reminders are sent again for the new time');
        $this->assertContains('booking.reschedule-accepted', $this->kinds('resident@demo.com'));

        // Provider asks for an evening slot (outside their own hours is fine for them); resident declines.
        $this->provider('reschedule', $booking, ['date' => '2026-12-16', 'time' => '19:00', 'reason' => 'Running late from another job.'])->assertOk();
        $this->resident('reschedule/respond', $booking, ['decision' => 'decline', 'note' => 'Too late for us.'])->assertOk()
            ->assertJsonPath('data.time', '15:00')
            ->assertJsonPath('data.reschedules.1.status', 'declined');
        $this->assertContains('booking.reschedule-declined', $this->kinds('provider@demo.com'));

        // Withdraw.
        $this->provider('reschedule', $booking, ['date' => '2026-12-17', 'time' => '09:00'])->assertOk();
        $this->resident('reschedule/withdraw', $booking)->assertStatus(409); // not theirs
        $this->provider('reschedule/withdraw', $booking)->assertOk()->assertJsonPath('data.reschedules.2.status', 'withdrawn');
        $this->assertContains('booking.reschedule-withdrawn', $this->kinds('resident@demo.com'));

        // The time fills up before the answer: accepting is refused, the request stays open.
        $this->resident('reschedule', $booking, ['date' => '2026-12-17', 'time' => '11:00'])->assertOk();
        $rival = $this->booked('2026-12-17', '11:00');
        $this->provider('accept', $rival)->assertOk();
        $this->provider('reschedule/respond', $booking, ['decision' => 'accept'])->assertUnprocessable()
            ->assertJsonPath('errors.time.0', 'The provider has another job around this time (counting 30 minutes to travel between jobs). Please choose another time.');

        // Starting the job closes the open request.
        $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', Booking::TIMEZONE));
        $this->provider('start', $booking)->assertOk()
            ->assertJsonPath('data.reschedules.3.status', 'expired')
            ->assertJsonPath('data.reschedules.3.responseNote', 'The job started.');
    }

    public function test_unanswered_request_lapses_when_its_time_passes(): void
    {
        $booking = $this->booked('2026-12-16', '10:00');
        $this->provider('accept', $booking)->assertOk();
        $this->provider('reschedule', $booking, ['date' => '2026-12-15', 'time' => '09:00'])->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-12-15 09:05', Booking::TIMEZONE));
        $result = app(BookingSweeper::class)->run();
        $this->assertSame(1, $result['reschedulesExpired']);
        $this->assertSame(BookingReschedule::EXPIRED, $booking->reschedules()->first()->status);
        $this->assertSame('2026-12-16', $booking->refresh()->booking_date->format('Y-m-d'));
        $this->assertContains('booking.reschedule-expired', $this->kinds('provider@demo.com'));
        $this->assertSame(0, app(BookingSweeper::class)->run()['reschedulesExpired']);
    }

    public function test_late_cancellations_need_a_reason_and_are_recorded(): void
    {
        // Pending, or accepted with more than 24 hours to go: free, no reason needed.
        $pending = $this->booked('2026-12-14', '15:00');
        $this->resident('cancel', $pending)->assertOk()
            ->assertJsonPath('data.cancellation', ['by' => 'resident', 'late' => false]);
        $early = $this->booked('2026-12-16', '10:00');
        $this->provider('accept', $early)->assertOk();
        $this->as('resident@demo.com')->getJson("/api/bookings/{$early->id}")
            ->assertJsonPath('data.isLateToCancel', false)
            ->assertJsonPath('data.lateCancelFrom', CarbonImmutable::parse('2026-12-15 10:00', Booking::TIMEZONE)->toIso8601String());
        $this->resident('cancel', $early)->assertOk()->assertJsonPath('data.cancellation.late', false);

        // Accepted, starts in 6 hours: a reason is required and it is recorded.
        $late = $this->booked('2026-12-14', '14:00');
        $this->provider('accept', $late)->assertOk();
        $this->resident('cancel', $late)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->resident('cancel', $late, ['reason' => 'ok'])->assertUnprocessable();
        $this->resident('cancel', $late, ['reason' => 'Family emergency, sorry.'])->assertOk()
            ->assertJsonPath('data.cancellation', ['by' => 'resident', 'late' => true]);

        // The provider sees the count on the resident's next request.
        $next = $this->booked('2026-12-17', '10:00');
        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$next->id}")
            ->assertJsonPath('data.resident.lateCancellations', 1);
        $this->as('resident@demo.com')->getJson("/api/bookings/{$next->id}")
            ->assertJsonPath('data.resident.lateCancellations', null);

        // Provider cancels late: recorded on the provider, visible to admins.
        $this->provider('accept', $next)->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 20:00', Booking::TIMEZONE));
        $this->provider('cancel', $next, ['reason' => 'My van broke down.'])->assertOk()
            ->assertJsonPath('data.cancellation', ['by' => 'provider', 'late' => true]);
        $this->as('admin@demo.com')->getJson("/api/admin/providers/{$this->santos->id}")
            ->assertJsonPath('data.lateCancellations', 1);
        $this->as('admin@demo.com')->getJson("/api/admin/bookings/{$next->id}")
            ->assertJsonPath('data.provider.lateCancellations', 1)
            ->assertJsonPath('data.resident.lateCancellations', 1);

        // Once the appointment time has passed (the provider didn't come), cancelling isn't late.
        $missed = $this->booked('2026-12-17', '09:00');
        $this->provider('accept', $missed)->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-12-17 11:00', Booking::TIMEZONE));
        $this->resident('cancel', $missed)->assertOk()->assertJsonPath('data.cancellation.late', false);
    }
}
