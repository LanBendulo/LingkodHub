<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

/**
 * Real job times: each job records how long it took (Start to Mark as done); providers set their own usual time per
 * service (half to double the catalogue time), which new bookings block; after 5 finished jobs they get a suggestion;
 * admins compare real times with the catalogue estimates and can change an estimate.
 */
class JobTimesTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        // Santos Home Services: Window Cleaning (1–2 hours), Faucet Repair (30–45 mins per faucet), Leak Repair (inspection).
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

    private function setTime(string $service, ?int $minutes)
    {
        return $this->as('provider@demo.com')->patchJson('/api/provider/services/'.$this->serviceId($service), ['duration_minutes' => $minutes]);
    }

    private function myService(string $name): array
    {
        return collect($this->as('provider@demo.com')->getJson('/api/provider/services')->assertOk()->json('data.services'))
            ->firstWhere('name', $name);
    }

    /** Finished jobs with these real times (in minutes), made from one real booking. */
    private function finished(string $service, array $minutes, int $quantity = 1, string $status = Booking::STATUS_COMPLETED): void
    {
        $template = Booking::findOrFail($this->book($service, '06:00', $quantity, '2026-12-20')->assertCreated()->json('data.id'));
        foreach ($minutes as $i => $actual) {
            $copy = $template->replicate();
            $copy->fill(['booking_date' => '2026-11-'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 'status' => $status]);
            $copy->actual_minutes = $actual;
            $copy->save();
        }
        $template->update(['status' => Booking::STATUS_CANCELLED]); // only the copies count
    }

    public function test_a_job_records_how_long_it_really_took(): void
    {
        $id = $this->book('Window Cleaning', '10:00', date: '2026-12-14')->assertCreated()->json('data.id');
        $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$id}/accept")->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:02', Booking::TIMEZONE));
        $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$id}/start")->assertOk()
            ->assertJsonPath('data.actualMinutes', null);
        $this->assertNotNull(Booking::find($id)->started_at);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 11:12', Booking::TIMEZONE));
        $this->addAfterPhoto($id);
        $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$id}/complete")->assertOk()
            ->assertJsonPath('data.actualMinutes', 70)
            ->assertJsonPath('data.actualTime', '1 hr 10 mins')
            ->assertJsonPath('data.durationMinutes', 120);

        // The resident sees it too, and confirming doesn't change it.
        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/confirm")->assertOk();
        $this->as('resident@demo.com')->getJson("/api/bookings/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.actualTime', '1 hr 10 mins');
    }

    public function test_a_provider_sets_their_own_usual_time_within_half_to_double(): void
    {
        $window = $this->myService('Window Cleaning')['time'];
        $this->assertSame(120, $window['catalogMinutes']);
        $this->assertNull($window['ownMinutes']);
        $this->assertSame([60, 90, 120, 150, 180, 240], array_column($window['options'], 'minutes'));

        $this->setTime('Window Cleaning', 45)->assertUnprocessable()
            ->assertJsonValidationErrors(['duration_minutes' => 'Choose a usual time between 1 hour and 4 hours.']);
        $this->setTime('Window Cleaning', 90)->assertOk()
            ->assertJsonPath('message', 'Window Cleaning: new bookings will keep you busy for 1.5 hours.');

        $window = $this->myService('Window Cleaning')['time'];
        $this->assertSame([90, 90, '1.5 hours'], [$window['ownMinutes'], $window['minutes'], $window['label']]);

        // New bookings block the provider's time; residents see it on the profile.
        $this->book('Window Cleaning', '09:00')->assertCreated()->assertJsonPath('data.durationMinutes', 90)->assertJsonPath('data.endTime', '10:30');
        $services = collect($this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")->assertOk()->json('data.services'))->keyBy('name');
        $this->assertSame([90, '1.5 hours'], [$services['Window Cleaning']['durationMinutes'], $services['Window Cleaning']['usualTime']]);
        $this->assertNull($services['Faucet Repair']['usualTime']);
        $this->assertSame('1–2 hours', $services['Window Cleaning']['estimatedDuration']);

        // Per-unit services: the time is per unit (catalogue 45 mins: 20 mins to 1.5 hours).
        $this->assertSame([20, 30, 45, 60, 90], array_column($this->myService('Faucet Repair')['time']['options'], 'minutes'));
        $this->setTime('Faucet Repair', 30)->assertOk();
        $this->book('Faucet Repair', '13:00', 3)->assertCreated()->assertJsonPath('data.durationMinutes', 90);
        $slots = collect($this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}/slots?date=2026-12-15&service="
            .$this->serviceId('Faucet Repair').'&quantity=2')->assertOk()->json('data'));
        $this->assertSame(60, $slots['minutes']); // 2 faucets at 30 mins each

        // From the edit dialog (the price is always sent): the message says what changed.
        $outlet = '/api/provider/services/'.$this->serviceId('Outlet Repair');
        $price = $this->myService('Outlet Repair')['price'];
        $this->as('provider@demo.com')->patchJson($outlet, ['price' => $price, 'duration_minutes' => 30])->assertOk()
            ->assertJsonPath('message', 'Outlet Repair: new bookings will keep you busy for 30 mins.');
        $this->as('provider@demo.com')->patchJson($outlet, ['price' => $price + 10, 'duration_minutes' => 60])->assertOk()
            ->assertJsonPath('message', 'Outlet Repair updated. The new price and usual time apply to new bookings only.');
        $this->as('provider@demo.com')->patchJson($outlet, ['price' => $price, 'duration_minutes' => 60])->assertOk()
            ->assertJsonPath('message', 'Outlet Repair updated. New prices apply to new bookings only.');

        // Choosing the catalogue time (or nothing) goes back to LingkodHub's estimate.
        $this->setTime('Window Cleaning', 120)->assertOk();
        $this->assertNull($this->myService('Window Cleaning')['time']['ownMinutes']);
        $this->setTime('Faucet Repair', null)->assertOk();
        $this->assertSame(45, $this->myService('Faucet Repair')['time']['minutes']);
    }

    public function test_a_usual_time_is_suggested_after_five_finished_jobs(): void
    {
        // Ignored: too quick, too long, not confirmed yet.
        $this->finished('Window Cleaning', [50, 55, 60, 2, 800]);
        $this->finished('Window Cleaning', [70], status: Booking::STATUS_FOR_CONFIRMATION);
        $time = $this->myService('Window Cleaning')['time'];
        $this->assertSame([3, 5, null, null], [$time['timedJobs'], $time['jobsNeeded'], $time['typicalMinutes'], $time['suggestedMinutes']]);

        $this->finished('Window Cleaning', [65, 72]);
        $time = $this->myService('Window Cleaning')['time'];
        $this->assertSame([5, 60, '1 hour', 60, '1 hour'],
            [$time['timedJobs'], $time['typicalMinutes'], $time['typicalLabel'], $time['suggestedMinutes'], $time['suggestedLabel']]);

        // Taking the suggestion removes it.
        $this->setTime('Window Cleaning', 60)->assertOk();
        $this->assertNull($this->myService('Window Cleaning')['time']['suggestedMinutes']);

        // Per-unit jobs count per unit: 2 faucets in 100 mins = 50 mins each, rounded up to the next choice.
        $this->finished('Faucet Repair', [100, 100, 96, 110, 100], quantity: 2);
        $this->assertSame([50, 60], [$this->myService('Faucet Repair')['time']['typicalMinutes'], $this->myService('Faucet Repair')['time']['suggestedMinutes']]);
    }

    public function test_admins_compare_real_times_and_change_an_estimate(): void
    {
        $this->finished('Window Cleaning', [50, 55, 60, 65, 72]);      // typical 1 hour, half of the 2 hours blocked
        $this->finished('Faucet Repair', [100, 110, 120, 130, 140], 2); // 1 hr per faucet, more than the 45 mins blocked
        $this->finished('Leak Repair', [30]);                          // inspection only (no quote accepted): not counted
        $this->setTime('Faucet Repair', 20)->assertOk();

        $this->as('resident@demo.com')->getJson('/api/admin/job-times')->assertForbidden();
        $response = $this->as('admin@demo.com')->getJson('/api/admin/job-times')->assertOk()
            ->assertJsonPath('meta.timedJobs', 10)
            ->assertJsonPath('meta.minJobs', 5);
        $rows = collect($response->json('data'))->keyBy('name');
        $this->assertSame(['Faucet Repair', 'Window Cleaning'], $rows->keys()->sort()->values()->all());
        $this->assertSame(['slower', 60, '1 hour', 'faucet', 1, 45], [
            $rows['Faucet Repair']['flag'], $rows['Faucet Repair']['typicalMinutes'], $rows['Faucet Repair']['typicalLabel'],
            $rows['Faucet Repair']['priceUnit'], $rows['Faucet Repair']['ownTimes'], $rows['Faucet Repair']['blockMinutes'],
        ]);
        $this->assertSame('faster', $rows['Window Cleaning']['flag']);

        $faucet = $rows['Faucet Repair']['id'];
        $this->as('admin@demo.com')->patchJson("/api/admin/services/{$faucet}/estimate", ['duration_from' => 90, 'duration_to' => 60])
            ->assertUnprocessable()->assertJsonValidationErrors(['duration_to' => 'The longest time must be at least the shortest time.']);
        $this->as('admin@demo.com')->patchJson("/api/admin/services/{$faucet}/estimate", ['duration_from' => 45, 'duration_to' => 50])
            ->assertUnprocessable()->assertJsonValidationErrors(['duration_to' => 'Choose a time from the list.']);
        $this->as('resident@demo.com')->patchJson("/api/admin/services/{$faucet}/estimate", ['duration_from' => 45, 'duration_to' => 60])->assertForbidden();

        // Changed to 2–4 hours: the provider's own 20 mins is now below half, so bookings use 2 hours until they choose again.
        $this->as('admin@demo.com')->patchJson("/api/admin/services/{$faucet}/estimate", ['duration_from' => 120, 'duration_to' => 240])
            ->assertOk()->assertJsonPath('message', 'Faucet Repair now usually takes 2–4 hours. New bookings block 4 hours; jobs already booked keep their time.');
        $this->assertSame(['2–4 hours', 240], [Service::find($faucet)->estimated_duration, Service::find($faucet)->duration_minutes]);
        $time = $this->myService('Faucet Repair')['time'];
        $this->assertSame([20, 120, true], [$time['ownMinutes'], $time['minutes'], $time['ownOutOfRange']]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'service.estimate-changed']);
    }
}
