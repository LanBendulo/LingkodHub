<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jobs can't overlap: an accepted job keeps the provider busy for the longer end of its service's
 * estimate (times the units for per-unit services), plus 30 minutes to travel to the next one, and it
 * must finish within the provider's working hours (6:00 AM to 9:00 PM when they have not set any).
 */
class JobOverlapTest extends TestCase
{
    use RefreshDatabase;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        // Santos Home Services, no working hours: Window Cleaning (1–2 hours), Faucet Repair and Outlet Repair
        // (30–45 mins per faucet / outlet), Leak Repair (an inspection, 45–60 mins).
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        $this->santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function serviceId(string $name): int
    {
        return $this->santos->providerServices()->whereHas('service', fn ($q) => $q->where('name', $name))->value('id');
    }

    private function book(string $service, string $time, int $quantity = 1, string $date = '2026-12-15')
    {
        return $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->serviceId($service),
            'booking_date' => $date,
            'booking_time' => $time,
            'quantity' => $quantity,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Please call when you arrive.',
            'payment_method' => 'cash',
        ]);
    }

    private function accepted(string $service, string $time, int $quantity = 1): Booking
    {
        $booking = Booking::findOrFail($this->book($service, $time, $quantity)->assertCreated()->json('data.id'));
        $this->provider('accept', $booking)->assertOk();

        return $booking->refresh();
    }

    private function provider(string $action, Booking $booking)
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}");
    }

    private function slots(string $query): array
    {
        return collect($this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-15&{$query}")
            ->assertOk()->json('data.slots'))->mapWithKeys(fn ($s) => [$s['time'] => $s['reason'] ?? 'free'])->all();
    }

    public function test_a_job_lasts_the_longer_estimate_times_the_units(): void
    {
        $this->book('Faucet Repair', '09:00', 3)->assertCreated()
            ->assertJsonPath('data.durationMinutes', 135)
            ->assertJsonPath('data.duration', '2 hours 15 minutes')
            ->assertJsonPath('data.endTime', '11:15');
        $this->book('Window Cleaning', '12:00')->assertCreated()->assertJsonPath('data.durationMinutes', 120);
        // An inspection is one visit, whatever quantity is sent.
        $this->book('Leak Repair', '15:00', 3)->assertCreated()->assertJsonPath('data.durationMinutes', 60);

        // The profile gives each service's length (per unit for per-unit services), for the booking form.
        $services = collect($this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")->json('data.services'))
            ->pluck('durationMinutes', 'name');
        $this->assertSame(45, $services['Faucet Repair']);
        $this->assertSame(120, $services['Window Cleaning']);
    }

    public function test_an_accepted_job_blocks_its_length_and_travel_time(): void
    {
        $this->accepted('Window Cleaning', '10:00'); // busy 10:00–12:00, then 30 minutes to travel

        $this->book('Window Cleaning', '12:00')->assertUnprocessable()->assertJsonValidationErrors([
            'booking_time' => 'The provider has another job around this time (counting 30 minutes to travel between jobs). Please choose another time.',
        ]);
        $this->book('Window Cleaning', '12:30')->assertCreated();
        $this->book('Window Cleaning', '08:00')->assertUnprocessable(); // would end at 10:00, with no time to travel
        $this->book('Window Cleaning', '07:30')->assertCreated();       // ends 9:30, 30 minutes before the next job
        $this->book('Outlet Repair', '09:00')->assertUnprocessable();   // 45 minutes: ends 9:45, too close to 10:00
        $this->book('Outlet Repair', '08:45')->assertCreated();

        // Requests waiting for an answer don't block anyone.
        $this->book('Faucet Repair', '13:00', 2)->assertCreated();
        $this->book('Outlet Repair', '13:30')->assertCreated();

        // The time slots on the booking form agree.
        $window = $this->slots('service='.$this->serviceId('Window Cleaning'));
        $this->assertSame(['booked', 'booked', 'booked', 'booked', 'free'], [$window['08:00'], $window['09:00'], $window['10:00'], $window['12:00'], $window['13:00']]);
        $this->assertSame('free', $window['07:00']);
        $this->assertSame('too-long', $window['20:00']); // would end at 22:00
    }

    public function test_overlapping_requests_cannot_both_be_accepted(): void
    {
        $first = Booking::findOrFail($this->book('Window Cleaning', '10:00')->json('data.id'));
        $second = Booking::findOrFail($this->book('Faucet Repair', '11:00')->json('data.id'));
        $later = Booking::findOrFail($this->book('Outlet Repair', '13:00')->json('data.id'));

        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$second->id}")->assertJsonPath('data.clash', null);
        $this->provider('accept', $first)->assertOk();

        $message = 'This overlaps your accepted job '.$first->reference().' (Dec 15, 10:00 AM to 12:00 PM). '
            .'Leave at least 30 minutes between jobs to travel. Ask the resident for another time, or decline.';
        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$second->id}")
            ->assertJsonPath('data.clash.reference', $first->reference())
            ->assertJsonPath('data.clash.message', $message);
        $this->provider('accept', $second)->assertStatus(409)->assertJsonPath('message', $message);
        $this->assertSame(Booking::STATUS_PENDING, $second->refresh()->status);

        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$later->id}")->assertJsonPath('data.clash', null);
        $this->provider('accept', $later)->assertOk();
        // The resident never sees the provider's other jobs.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$second->id}")->assertJsonPath('data.clash', null);
    }

    public function test_a_job_must_finish_within_working_hours(): void
    {
        // No hours set: jobs start from 6:00 AM to 8:00 PM and must be done by 9:00 PM.
        $this->book('Window Cleaning', '20:00')->assertUnprocessable()->assertJsonValidationErrors([
            'booking_time' => "This job can take up to 2 hours, so it would run past the provider's working hours. Please choose an earlier time.",
        ]);
        $this->book('Window Cleaning', '19:00')->assertCreated();
        $this->book('Outlet Repair', '20:00')->assertCreated(); // 45 minutes: done by 8:45 PM

        // 20 outlets take up to 15 hours: only a 6:00 AM start fits the day.
        $this->book('Outlet Repair', '07:00', 20)->assertUnprocessable()->assertJsonValidationErrors([
            'booking_time' => 'This job can take up to 15 hours, so it would run past the provider\'s working hours. Please choose an earlier time, or book fewer per visit.',
        ]);
        $slots = $this->slots('service='.$this->serviceId('Outlet Repair').'&quantity=20');
        $this->assertSame(['06:00'], array_keys(array_filter($slots, fn ($reason) => $reason === 'free')));

        // Working hours set: the job must fit inside the shift.
        $this->as('provider@demo.com')->putJson('/api/provider/schedule', [
            'hours' => [['day' => 2, 'start' => '08:00', 'end' => '12:00']], // Tuesday
            'service_areas' => ['Buhangin Proper'],
        ])->assertOk();
        $this->book('Window Cleaning', '10:30', date: '2026-12-22')->assertUnprocessable();
        $this->book('Window Cleaning', '10:00', date: '2026-12-22')->assertCreated();
    }

    public function test_moving_a_job_keeps_its_length(): void
    {
        $window = $this->accepted('Window Cleaning', '10:00');
        $this->accepted('Faucet Repair', '15:00'); // busy 15:00–15:45

        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-15&booking={$window->id}")
            ->assertJsonPath('data.minutes', 120);

        // 13:00–15:00 leaves no time to travel to the 15:00 job; 12:30 does.
        $this->as('resident@demo.com')->postJson("/api/bookings/{$window->id}/reschedule", ['date' => '2026-12-15', 'time' => '13:00'])
            ->assertUnprocessable()->assertJsonValidationErrors(['time' => 'another job around this time']);
        $this->as('resident@demo.com')->postJson("/api/bookings/{$window->id}/reschedule", ['date' => '2026-12-15', 'time' => '12:30'])
            ->assertOk();
    }
}
