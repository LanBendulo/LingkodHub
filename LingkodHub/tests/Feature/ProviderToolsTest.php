<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The provider's own tools: services and prices, profile editing, dashboard and analytics.
 * "Now" is Monday 2026-12-14 08:00 in Davao City.
 */
class ProviderToolsTest extends TestCase
{
    use RefreshDatabase;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // Santos Home Services: Window Cleaning 370, Faucet Repair 320, Outlet Repair 300, Leak Repair 250 (inspection)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        $this->santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function offering(string $name): ProviderService
    {
        return $this->santos->providerServices()->whereHas('service', fn ($q) => $q->where('name', $name))->firstOrFail();
    }

    /** A booking written straight to the database, with its history up to $status. */
    private function booking(string $service, string $date, string $status, array $extra = []): Booking
    {
        $resident = User::firstWhere('email', 'resident@demo.com');
        $ps = $this->offering($service);
        $booking = Booking::create([
            'resident_id' => $resident->residentProfile->id, 'provider_service_id' => $ps->id,
            'barangay_id' => Barangay::firstWhere('name', 'Buhangin Proper')->id,
            'booking_date' => $date, 'booking_time' => '10:00:00', 'address' => '12 Rizal St', 'notes' => 'Test',
            'platform_fee' => 30, 'total_amount' => (float) $ps->price + 30, 'status' => Booking::STATUS_PENDING,
            ...$extra,
        ]);
        $booking->history()->create(['status' => Booking::STATUS_PENDING, 'changed_by' => $resident->id]);
        $path = match ($status) {
            Booking::STATUS_PENDING => [],
            Booking::STATUS_DECLINED, Booking::STATUS_EXPIRED => [$status],
            Booking::STATUS_COMPLETED => [Booking::STATUS_CONFIRMED, Booking::STATUS_IN_PROGRESS, Booking::STATUS_FOR_CONFIRMATION, Booking::STATUS_COMPLETED],
            default => [Booking::STATUS_CONFIRMED, ...($status === Booking::STATUS_CONFIRMED ? [] : [$status])],
        };
        foreach ($path as $step) {
            $booking->changeStatus($step, null);
        }

        return $booking;
    }

    public function test_provider_manages_services_and_prices(): void
    {
        $this->as('provider@demo.com')->getJson('/api/provider/services')->assertOk()
            ->assertJsonCount(4, 'data.services') // sorted by name: Faucet, Leak, Outlet, Window
            ->assertJsonPath('data.services.3.name', 'Window Cleaning')
            ->assertJsonPath('data.services.3.minPrice', 300)
            ->assertJsonPath('data.services.3.maxPrice', 750)
            ->assertJsonPath('data.services.3.pricing', 'job')
            ->assertJsonPath('data.services.1.pricing', 'quote') // Leak Repair: its price is the inspection fee
            ->assertJsonPath('data.services.1.inspectionMinPrice', 150)
            ->assertJsonPath('data.services.1.inspectionMaxPrice', 350)
            ->assertJsonCount(Service::where('is_active', true)->count() - 4, 'data.catalog');

        $toilet = Service::firstWhere('name', 'Toilet Repair'); // ₱400–₱1,700
        $this->as('provider@demo.com')->postJson('/api/provider/services', ['service_id' => $toilet->id, 'price' => 1800])
            ->assertUnprocessable()->assertJsonPath('errors.price.0', 'The price for Toilet Repair must be between ₱400 and ₱1,700.');
        $this->as('provider@demo.com')->postJson('/api/provider/services', ['service_id' => $toilet->id, 'price' => 480, 'experience' => '  Ten years fixing toilets.  '])
            ->assertCreated()
            ->assertJsonPath('message', 'Toilet Repair added. Residents can book it now.')
            ->assertJsonCount(5, 'data.services');
        $this->assertSame('Ten years fixing toilets.', $this->offering('Toilet Repair')->experience);
        $this->as('provider@demo.com')->postJson('/api/provider/services', ['service_id' => $toilet->id, 'price' => 500])->assertStatus(409);

        // Price change: new bookings only.
        $booked = $this->booking('Window Cleaning', '2026-12-16', Booking::STATUS_CONFIRMED);
        $window = $this->offering('Window Cleaning');
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$window->id}", ['price' => 200])->assertUnprocessable();
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$window->id}", ['price' => 420])->assertOk()
            ->assertJsonPath('message', 'Window Cleaning updated. New prices apply to new bookings only.');
        $this->assertSame('400.00', $booked->refresh()->total_amount);
        $this->as('provider@demo.com')->getJson('/api/provider/services')
            ->assertJsonPath('data.services.4.price', 420)
            ->assertJsonPath('data.services.4.openBookings', 1);

        // A quote-based service: the price is the inspection fee, with its own range.
        $inspection = $this->offering('Leak Repair');
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$inspection->id}", ['price' => 420])
            ->assertUnprocessable()->assertJsonPath('errors.price.0', 'The inspection fee for Leak Repair must be between ₱150 and ₱350.');
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$inspection->id}", ['price' => 300])->assertOk();

        // Switching a service off hides it from residents.
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$window->id}", ['is_available' => false])->assertOk()
            ->assertJsonPath('message', "Window Cleaning is hidden. Residents can't book it until you turn it back on.");
        $names = collect($this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")->json('data.services'))->pluck('name');
        $this->assertNotContains('Window Cleaning', $names);
        $this->assertContains('Toilet Repair', $names);

        // Only their own.
        $other = ProviderProfile::create(['user_id' => User::factory()->create(['role' => 'provider'])->id, 'business_name' => 'Other Co']);
        $theirs = $other->providerServices()->create(['service_id' => $toilet->id, 'price' => 400, 'is_available' => true]);
        $this->as('provider@demo.com')->patchJson("/api/provider/services/{$theirs->id}", ['price' => 500])->assertNotFound();
        $this->as('resident@demo.com')->getJson('/api/provider/services')->assertForbidden();
    }

    public function test_provider_edits_their_profile_but_not_the_business_name(): void
    {
        $this->as('provider@demo.com')->putJson('/api/provider/profile', [
            'business_phone' => '12345', 'bio' => '', 'introduction' => '', 'experience_years' => 99,
            'address' => '', 'barangay' => 'Atlantis', 'postal_code' => '80',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'business_phone', 'bio', 'introduction', 'experience_years', 'address', 'barangay', 'postal_code',
        ]);

        $this->as('provider@demo.com')->putJson('/api/provider/profile', [
            'business_name' => 'Renamed Co',
            'business_phone' => '0917 555 1234',
            'bio' => 'Plumbing and electrical repairs in Buhangin.',
            'introduction' => 'Family business since 2010.',
            'experience_years' => 14,
            'address' => '45 Mabini St',
            'barangay' => 'Tigatto',
            'postal_code' => '8000',
        ])->assertOk()
            ->assertJsonPath('message', 'Profile saved.')
            ->assertJsonPath('data.businessName', 'Santos Home Services')
            ->assertJsonPath('data.businessPhone', '09175551234')
            ->assertJsonPath('data.barangay', 'Tigatto')
            ->assertJsonPath('data.experienceYears', 14)
            ->assertJsonPath('data.owner.email', 'provider@demo.com');

        Storage::fake('public');
        $this->as('provider@demo.com')->post('/api/provider/profile/logo', ['logo' => UploadedFile::fake()->create('logo.pdf', 10)], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $first = $this->as('provider@demo.com')->post('/api/provider/profile/logo', ['logo' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('message', 'Logo updated.')->json('data.logo');
        $firstPath = substr($first, strlen('/storage/'));
        Storage::disk('public')->assertExists($firstPath);
        $this->as('provider@demo.com')->post('/api/provider/profile/logo', ['logo' => UploadedFile::fake()->image('new.png')], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('public')->assertMissing($firstPath); // the old one is removed
        $this->as('provider@demo.com')->deleteJson('/api/provider/profile/logo')->assertOk()->assertJsonPath('data.logo', null);
        $this->assertSame([], Storage::disk('public')->allFiles('provider-logos'));
    }

    public function test_dashboard_and_analytics_use_real_bookings(): void
    {
        $today = $this->booking('Window Cleaning', '2026-12-14', Booking::STATUS_CONFIRMED);
        $this->booking('Faucet Repair', '2026-12-14', Booking::STATUS_IN_PROGRESS);
        $this->booking('Window Cleaning', '2026-12-15', Booking::STATUS_PENDING);
        $this->booking('Outlet Repair', '2026-12-18', Booking::STATUS_CONFIRMED);
        $this->booking('Outlet Repair', '2026-12-17', Booking::STATUS_DECLINED);
        $this->booking('Outlet Repair', '2026-12-17', Booking::STATUS_CANCELLED, ['cancelled_by' => 'provider', 'late_cancellation' => true]);
        // Completed: two this month (Window 370, Faucet 320), one in October (Window 370).
        $done1 = $this->booking('Window Cleaning', '2026-12-10', Booking::STATUS_COMPLETED);
        $this->booking('Faucet Repair', '2026-12-12', Booking::STATUS_COMPLETED);
        $old = $this->booking('Window Cleaning', '2026-10-05', Booking::STATUS_COMPLETED);
        Booking::whereKey($old->id)->toBase()->update(['created_at' => '2026-10-01 00:00:00']);
        Review::create(['booking_id' => $done1->id, 'resident_id' => $done1->resident_id, 'rating' => 4, 'review' => 'Good work.']);
        $this->santos->refreshRating();

        $this->as('provider@demo.com')->getJson('/api/provider/dashboard?range=7d')->assertOk()
            ->assertJsonPath('data.counts.pending', 1)
            ->assertJsonPath('data.counts.today', 2)
            ->assertJsonPath('data.counts.upcoming', 2) // today's confirmed job and the one on the 18th
            ->assertJsonPath('data.counts.inProgress', 1)
            ->assertJsonPath('data.period.completedJobs', 2)
            ->assertJsonPath('data.period.earnings', 690)
            ->assertJsonPath('data.rating.average', 4)
            ->assertJsonCount(2, 'data.today')
            ->assertJsonPath('data.today.0.id', $today->id)
            ->assertJsonCount(1, 'data.pendingRequests')
            ->assertJsonCount(1, 'data.upcoming');
        $this->as('provider@demo.com')->getJson('/api/provider/dashboard?range=1y')->assertUnprocessable();

        $data = $this->as('provider@demo.com')->getJson('/api/provider/analytics?range=30d')->assertOk()->json('data');
        $this->assertSame(8, $data['totals']['requests']); // everything except the October job
        $this->assertSame(1, $data['totals']['declined']);
        $this->assertSame(1, $data['totals']['cancelledByYou']);
        $this->assertSame(1, $data['totals']['lateCancellationsByYou']);
        $this->assertSame(2, $data['totals']['completedJobs']);
        $this->assertEquals(690, $data['totals']['earnings']);
        $this->assertEquals(345, $data['totals']['averageJobValue']);
        $this->assertEquals(86, $data['totals']['acceptRate']);      // 6 accepted of 7 answered
        $this->assertEquals(67, $data['totals']['completionRate']);  // 2 completed of 3 accepted jobs that are over
        $this->assertSame(1, $data['totals']['customers']);
        $this->assertSame(1, $data['totals']['repeatCustomers']);
        $this->assertSame(['Window Cleaning', 'Faucet Repair'], array_column($data['services'], 'name'));
        $this->assertEquals(4, $data['services'][0]['averageRating']);
        $this->assertCount(6, $data['monthly']);
        $this->assertSame(['2026-07', '2026-12'], [$data['monthly'][0]['month'], $data['monthly'][5]['month']]);
        $this->assertSame(1, $data['monthly'][3]['jobs']); // October
        $this->assertEquals(690, $data['monthly'][5]['earnings']);
        $this->assertSame(1, $data['ratings']['breakdown']['4']);

        $year = $this->as('provider@demo.com')->getJson('/api/provider/analytics?range=365d')->json('data.totals');
        $this->assertSame(3, $year['completedJobs']);

        // Today's schedule: the date filter on the booking list.
        $this->as('provider@demo.com')->getJson('/api/provider/bookings?from=2026-12-14&to=2026-12-14&sort=date')
            ->assertOk()->assertJsonCount(2, 'data');
    }
}
