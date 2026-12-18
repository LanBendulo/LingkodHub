<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Booking;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin Settings > Booking rules, Reports (summary + CSV) and Demand Analytics.
 * "Now" is Monday 2026-12-14 08:00 in Davao City.
 */
class AdminReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $provider;

    private User $resident;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        $this->provider = User::firstWhere('email', 'provider@demo.com');
        $this->resident = User::firstWhere('email', 'resident@demo.com');
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function booking(string $date, string $status, string $time = '10:00', string $barangay = 'Buhangin Proper'): Booking
    {
        $ps = $this->provider->providerProfile->providerServices()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))->firstOrFail(); // ₱370 for the job
        $booking = Booking::create([
            'resident_id' => $this->resident->residentProfile->id, 'provider_service_id' => $ps->id,
            'barangay_id' => Barangay::firstWhere('name', $barangay)->id,
            'booking_date' => $date, 'booking_time' => "{$time}:00", 'address' => '12 Rizal St', 'notes' => 'Test',
            'platform_fee' => 20, 'total_amount' => (float) $ps->price + 20, 'status' => Booking::STATUS_PENDING,
        ]);
        $booking->history()->create(['status' => Booking::STATUS_PENDING, 'changed_by' => $this->resident->id]);
        $booking->payment()->create(['amount' => $booking->total_amount, 'payment_method' => 'cash', 'status' => 'pending']);
        $path = match ($status) {
            Booking::STATUS_PENDING => [],
            Booking::STATUS_COMPLETED => [Booking::STATUS_CONFIRMED, Booking::STATUS_IN_PROGRESS, Booking::STATUS_FOR_CONFIRMATION, Booking::STATUS_COMPLETED],
            Booking::STATUS_DECLINED => [Booking::STATUS_DECLINED],
            default => [Booking::STATUS_CONFIRMED, ...($status === Booking::STATUS_CONFIRMED ? [] : [$status])],
        };
        foreach ($path as $step) {
            $booking->changeStatus($step, $this->provider);
        }
        if ($status === Booking::STATUS_COMPLETED) {
            $booking->payment->update(['status' => 'paid', 'paid_at' => now()]);
        }

        return $booking->fresh();
    }

    public function test_admin_changes_the_booking_rules(): void
    {
        $this->as('admin@demo.com')->getJson('/api/admin/settings/booking-rules')->assertOk()
            ->assertJsonPath('data.lateCancelHours', 24)
            ->assertJsonPath('data.confirmWithinHours', 48)
            ->assertJsonPath('data.providerSignupsOpen', true)
            ->assertJsonPath('data.limits.lateCancelHours', ['min' => 1, 'max' => 72]);

        $this->as('admin@demo.com')->putJson('/api/admin/settings/booking-rules', [
            'late_cancel_hours' => 0, 'confirm_within_hours' => 500, 'provider_signups_open' => 'maybe',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['late_cancel_hours', 'confirm_within_hours', 'provider_signups_open'])
            ->assertJsonPath('errors.late_cancel_hours.0', 'Choose between 1 and 72 hours.');
        $this->as('provider@demo.com')->putJson('/api/admin/settings/booking-rules', [
            'late_cancel_hours' => 6, 'confirm_within_hours' => 24, 'provider_signups_open' => false,
        ])->assertForbidden();

        $this->as('admin@demo.com')->putJson('/api/admin/settings/booking-rules', [
            'late_cancel_hours' => 6, 'confirm_within_hours' => 48, 'provider_signups_open' => false,
        ])->assertOk()->assertJsonPath('message', 'Booking rules saved.')
            ->assertJsonPath('data.lateCancelHours', 6)->assertJsonPath('data.providerSignupsOpen', false);
        $this->assertSame('Booking rules changed: late-cancel window 24 h to 6 h, provider sign-ups closed.',
            ActivityLog::where('action', 'settings.booking-rules')->value('description'));
        $this->getJson('/api/platform')->assertOk()->assertJsonPath('data', [
            'lateCancelHours' => 6, 'confirmWithinHours' => 48, 'providerSignupsOpen' => false,
        ]);

        // Saving the same values again changes nothing and logs nothing.
        $this->as('admin@demo.com')->putJson('/api/admin/settings/booking-rules', [
            'late_cancel_hours' => 6, 'confirm_within_hours' => 48, 'provider_signups_open' => false,
        ])->assertOk()->assertJsonPath('message', 'Nothing changed.');
        $this->assertSame(1, ActivityLog::where('action', 'settings.booking-rules')->count());
    }

    public function test_the_late_cancel_window_follows_the_setting(): void
    {
        // Accepted, starts in 10 hours: late under the default 24 hours.
        $booking = $this->booking('2026-12-14', Booking::STATUS_CONFIRMED, '18:00');
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.isLateToCancel', true)->assertJsonPath('data.rules.lateCancelHours', 24);

        Setting::put('late_cancel_hours', 6);
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.isLateToCancel', false)
            ->assertJsonPath('data.lateCancelFrom', CarbonImmutable::parse('2026-12-14 12:00', Booking::TIMEZONE)->toIso8601String());

        $this->travelTo(CarbonImmutable::parse('2026-12-14 13:00', Booking::TIMEZONE));
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonPath('errors.reason.0', 'The job starts in less than 6 hours, so please tell the provider why you are cancelling (at least 5 characters).');
    }

    public function test_reports_summary_and_csv_downloads(): void
    {
        $this->booking('2026-12-10', Booking::STATUS_COMPLETED);
        $this->booking('2026-12-16', Booking::STATUS_DECLINED, '10:00', 'Agdao Proper');
        $this->booking('2026-12-18', Booking::STATUS_PENDING);
        // A name that a spreadsheet would run as a formula.
        $this->resident->update(['first_name' => '=HYPERLINK("http://evil.test")']);

        $data = $this->as('admin@demo.com')->getJson('/api/admin/reports?from=2026-12-01&to=2026-12-14')->assertOk()->json('data');
        $this->assertSame(['2026-12-01', '2026-12-14', 14], [$data['from'], $data['to'], $data['days']]);
        $this->assertSame(3, $data['summary']['requests']);
        $this->assertSame(1, $data['summary']['completed']);
        $this->assertSame(1, $data['summary']['unanswered']);
        $this->assertEquals(20, $data['summary']['platformFees']);
        $this->assertSame(['completed' => 1, 'declined' => 1, 'pending' => 1], collect($data['statuses'])->sortKeys()->all());
        $this->assertEquals(390, $data['money']['receivedTotal']);
        $this->assertSame(['bookings' => 3, 'payments' => 3], collect($data['rows'])->only(['bookings', 'payments'])->all());
        $this->assertSame(Barangay::count(), $data['rows']['barangays']);
        $this->assertSame('Santos Home Services', $data['providers'][0]['businessName']);

        // Defaults to this month so far; periods over a year and reversed dates are refused.
        $this->as('admin@demo.com')->getJson('/api/admin/reports')->assertOk()->assertJsonPath('data.from', '2026-12-01');
        $this->as('admin@demo.com')->getJson('/api/admin/reports?from=2025-01-01&to=2026-12-14')->assertUnprocessable();
        $this->as('admin@demo.com')->getJson('/api/admin/reports?from=2026-12-10&to=2026-12-01')->assertUnprocessable();

        $csv = $this->as('admin@demo.com')->get('/api/admin/reports/bookings.csv?from=2026-12-01&to=2026-12-14');
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertDownload('lingkodhub-bookings-2026-12-01-to-2026-12-14.csv');
        $lines = array_values(array_filter(explode("\n", $csv->streamedContent())));
        $this->assertCount(4, $lines);
        $this->assertStringStartsWith("\xEF\xBB\xBFReference,", $lines[0]);
        $this->assertStringContainsString('"\'=HYPERLINK(""http://evil.test"")', $csv->streamedContent());
        $this->assertStringNotContainsString(',=HYPERLINK', $csv->streamedContent());

        foreach (['payments', 'providers', 'services', 'barangays'] as $type) {
            $this->as('admin@demo.com')->get("/api/admin/reports/{$type}.csv?from=2026-12-01&to=2026-12-14")->assertOk();
        }
        $this->as('admin@demo.com')->get('/api/admin/reports/passwords.csv')->assertNotFound();
        $this->as('provider@demo.com')->get('/api/admin/reports/bookings.csv')->assertForbidden();
    }

    public function test_demand_analytics(): void
    {
        $this->booking('2026-12-10', Booking::STATUS_COMPLETED);
        $this->booking('2026-12-16', Booking::STATUS_DECLINED, '14:00', 'Agdao Proper');
        $this->booking('2026-12-19', Booking::STATUS_PENDING, '14:00');

        $data = $this->as('admin@demo.com')->getJson('/api/admin/demand?range=30d')->assertOk()->json('data');
        $this->assertSame(3, $data['summary']['requests']);
        $this->assertSame(33, $data['summary']['completionRate']);
        $this->assertSame(0, $data['summary']['medianResponseMinutes'], 'answered in the same test second');
        $this->assertSame(0, $data['previous']['requests']);
        $this->assertSame(100, $data['categories'][0]['share']);
        $this->assertSame(3, $data['services'][0]['requests']);

        $agdao = collect($data['barangays'])->firstWhere('name', 'Agdao Proper');
        $this->assertSame([1, 1, 0], [$agdao['requests'], $agdao['unanswered'], $agdao['providers']]);
        $this->assertSame(Barangay::count() - $data['coverage']['served'], $data['coverage']['unserved']);

        $weekdays = collect($data['timing']['weekdays'])->pluck('requests', 'short')->all();
        $this->assertSame(['Mon' => 0, 'Tue' => 0, 'Wed' => 1, 'Thu' => 1, 'Fri' => 0, 'Sat' => 1, 'Sun' => 0], $weekdays);
        $this->assertSame(2, collect($data['timing']['hours'])->firstWhere('hour', 14)['requests']);

        $this->assertCount(12, $data['monthly']);
        $this->assertSame(['month' => '2026-12', 'requests' => 3, 'completed' => 1], collect(end($data['monthly']))->only(['month', 'requests', 'completed'])->all());
        $this->assertSame('Santos Home Services', $data['providers'][0]['businessName']);

        $this->as('admin@demo.com')->getJson('/api/admin/demand?range=12m')->assertOk()->assertJsonPath('data.from', '2025-12-15');
        $this->as('admin@demo.com')->getJson('/api/admin/demand?range=5y')->assertUnprocessable();
        $this->as('resident@demo.com')->getJson('/api/admin/demand')->assertForbidden();
    }
}
