<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingReschedule;
use App\Models\ProviderDayOff;
use App\Models\ProviderProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Providers mark whole days off (holidays, leave) on top of their weekly hours. Residents can't book
 * those days; unanswered requests on them are declined; accepted jobs must be moved or cancelled first.
 */
class DaysOffTest extends TestCase
{
    use RefreshDatabase;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // Santos Home Services, no weekly hours (any day 6 AM to 9 PM)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        $this->santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function addDaysOff(array $data)
    {
        return $this->as('provider@demo.com')->postJson('/api/provider/days-off', $data);
    }

    private function book(string $date, string $time = '10:00')
    {
        return $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->santos->providerServices()->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))->value('id'),
            'booking_date' => $date,
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Two-storey house.',
            'payment_method' => 'cash',
        ]);
    }

    private function booked(string $date, string $time = '10:00'): Booking
    {
        return Booking::findOrFail($this->book($date, $time)->assertCreated()->json('data.id'));
    }

    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->all();
    }

    public function test_provider_adds_and_removes_days_off(): void
    {
        $this->addDaysOff([])->assertJsonValidationErrors(['start_date' => 'Choose the first day off.']);
        $this->addDaysOff(['start_date' => '2026-12-13'])->assertJsonValidationErrors(['start_date' => 'today or later']);
        $this->addDaysOff(['start_date' => '2026-12-24', 'end_date' => '2026-12-23'])->assertJsonValidationErrors('end_date');
        $this->addDaysOff(['start_date' => '2028-01-01'])->assertJsonValidationErrors(['start_date' => 'up to a year ahead']);

        $this->addDaysOff(['start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'reason' => 'Christmas with family'])
            ->assertCreated()
            ->assertJsonPath('message', "Day off added: Dec 24 – Dec 26. Residents can't book you then.")
            ->assertJsonPath('data.daysOff.0', [
                'id' => ProviderDayOff::sole()->id, 'start' => '2026-12-24', 'end' => '2026-12-26',
                'label' => 'Dec 24 – Dec 26', 'reason' => 'Christmas with family',
            ]);
        $this->addDaysOff(['start_date' => '2026-12-26', 'end_date' => '2026-12-27'])
            ->assertJsonValidationErrors(['start_date' => 'already days off']);
        $this->addDaysOff(['start_date' => '2026-12-31'])->assertCreated()->assertJsonPath('data.daysOff.1.label', 'Dec 31');

        // Residents can't book those days, and see them (without the reason).
        $this->book('2026-12-25')->assertJsonValidationErrors([
            'booking_time' => 'The provider is not available on Dec 25 (off Dec 24 – Dec 26). Please choose another date.',
        ]);
        $this->book('2026-12-31')->assertJsonValidationErrors([
            'booking_time' => 'The provider is not available on Dec 31. Please choose another date.',
        ]);
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-24")
            ->assertJsonPath('data.dayOff', true)->assertJsonPath('data.closed', 'day-off')->assertJsonPath('data.slots', []);
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-23")
            ->assertJsonPath('data.dayOff', false)->assertJsonPath('data.closed', null);
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")
            ->assertJsonCount(2, 'data.daysOff')
            ->assertJsonPath('data.daysOff.0.label', 'Dec 24 – Dec 26')
            ->assertJsonPath('data.daysOff.0.reason', null);

        // Removing one opens the day again; only the provider's own can be removed.
        $id = ProviderDayOff::firstWhere('start_date', '2026-12-31')->id;
        $this->as('resident@demo.com')->deleteJson("/api/provider/days-off/{$id}")->assertForbidden();
        $this->as('provider@demo.com')->deleteJson("/api/provider/days-off/{$id}")->assertOk()
            ->assertJsonPath('message', 'Day off removed: Dec 31. Residents can book you then again.')
            ->assertJsonCount(1, 'data.daysOff');
        $this->book('2026-12-31')->assertCreated();

        // Past days off drop off the lists.
        $this->travelTo(CarbonImmutable::parse('2026-12-27 08:00', Booking::TIMEZONE));
        $this->as('provider@demo.com')->getJson('/api/provider/schedule')->assertJsonPath('data.daysOff', []);
    }

    public function test_days_off_decline_unanswered_requests_but_not_accepted_jobs(): void
    {
        $sunday = $this->booked('2026-12-20');
        $monday = $this->booked('2026-12-21', '14:00');
        $job = $this->booked('2026-12-22');
        $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$job->id}/accept")->assertOk();

        // An accepted job on those dates: refused, nothing changes.
        $this->addDaysOff(['start_date' => '2026-12-20', 'end_date' => '2026-12-22'])->assertUnprocessable()
            ->assertJsonPath('message', 'You have accepted a job on these dates: '.$job->reference().' (Dec 22, 10:00 AM). '
                .'Move it to another day (ask the resident) or cancel first, then add the day off.')
            ->assertJsonPath('jobs.0.id', $job->id)
            ->assertJsonPath('jobs.0.service', 'Window Cleaning');
        $this->assertSame(0, ProviderDayOff::count());
        $this->assertSame(Booking::STATUS_PENDING, $sunday->refresh()->status);

        // Without the job's day: the two unanswered requests are declined and the resident is told.
        $this->addDaysOff(['start_date' => '2026-12-20', 'end_date' => '2026-12-21', 'reason' => 'Out of town'])->assertCreated()
            ->assertJsonPath('message', "Day off added: Dec 20 – Dec 21. Residents can't book you then. "
                .'2 unanswered requests were declined, and the residents were told.');
        foreach ([$sunday, $monday] as $booking) {
            $booking->refresh();
            $this->assertSame(Booking::STATUS_DECLINED, $booking->status);
            $this->assertStringStartsWith('The provider is not available on Dec 2', $booking->cancel_reason);
            $this->assertSame('Declined automatically: the provider took the day off.', $booking->history()->where('status', Booking::STATUS_DECLINED)->sole()->remarks);
        }
        $this->assertSame(['booking.declined', 'booking.declined'], array_values(array_filter(
            $this->kinds('resident@demo.com'), fn ($kind) => $kind === 'booking.declined')));
        $this->assertSame(Booking::STATUS_CONFIRMED, $job->refresh()->status);

        // A resident's request to move the accepted job onto a new day off is declined too.
        $this->as('resident@demo.com')->postJson("/api/bookings/{$job->id}/reschedule", ['date' => '2026-12-23', 'time' => '10:00'])
            ->assertOk();
        $this->addDaysOff(['start_date' => '2026-12-23'])->assertCreated()
            ->assertJsonPath('message', "Day off added: Dec 23. Residents can't book you then. "
                .'1 request to move a job onto these dates was declined.');
        $this->assertSame(BookingReschedule::DECLINED, $job->reschedules()->sole()->status);
        $this->assertSame('2026-12-22', $job->refresh()->booking_date->format('Y-m-d'));
        $this->assertContains('booking.reschedule-declined', $this->kinds('resident@demo.com'));

        // Asking to move a job onto a day off is refused from the start.
        $this->as('resident@demo.com')->postJson("/api/bookings/{$job->id}/reschedule", ['date' => '2026-12-21', 'time' => '10:00'])
            ->assertJsonValidationErrors(['time' => 'not available on Dec 21']);
    }
}
