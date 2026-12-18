<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\ProviderAvailability;
use App\Models\ProviderProfile;
use App\Models\ResidentProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProviderDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Seeds "Santos Home Services" (approved) in Buhangin Proper: Window Cleaning 370, Faucet Repair 320,
        // Outlet Repair 300, and Leak Repair with a 250 inspection fee (quoted after the inspection).
        $this->seed(DatabaseSeeder::class);
    }

    /** Creates a provider. $services maps service name => price. */
    private function provider(string $business, array $services, array $options = []): ProviderProfile
    {
        $user = User::create([
            'first_name' => $options['first_name'] ?? 'Test',
            'last_name' => $options['last_name'] ?? 'Owner',
            'email' => strtolower(str_replace(' ', '.', $business)).'@example.com',
            'password' => Hash::make('secret123'),
            'phone' => '09170000000',
            'role' => 'provider',
            'status' => $options['account'] ?? 'active',
        ]);
        $barangay = Barangay::firstWhere('name', $options['barangay'] ?? 'Buhangin Proper');
        $profile = ProviderProfile::create([
            'user_id' => $user->id,
            'business_name' => $business,
            'business_phone' => '09179999999',
            'barangay_id' => $barangay->id,
            'address' => '12 Secret St',
            'verification_status' => $options['status'] ?? 'approved',
            'is_verified' => ($options['status'] ?? 'approved') === 'approved',
            'experience_years' => 2,
        ]);
        $profile->forceFill([
            'average_rating' => $options['rating'] ?? 0,
            'total_reviews' => $options['reviews'] ?? 0,
        ])->save();
        $profile->serviceAreas()->attach($barangay->id);
        foreach ($services as $name => $price) {
            $profile->providerServices()->create([
                'service_id' => Service::firstWhere('name', $name)->id,
                'price' => $price,
                'is_available' => $options['available'] ?? true,
            ]);
        }

        return $profile;
    }

    private function resident(): static
    {
        return $this->withToken(User::firstWhere('email', 'resident@demo.com')->createToken('t')->plainTextToken);
    }

    private function names(string $query = ''): array
    {
        return $this->resident()->getJson('/api/providers'.$query)->assertOk()->json('data.*.businessName');
    }

    public function test_directory_requires_login(): void
    {
        $this->getJson('/api/providers')->assertUnauthorized();
        $this->getJson('/api/providers/1')->assertUnauthorized();
    }

    public function test_only_approved_active_providers_with_bookable_services_are_listed(): void
    {
        $hidden = [
            $this->provider('Pending Co', ['Leak Repair' => 400], ['status' => 'pending']),
            $this->provider('Rejected Co', ['Leak Repair' => 400], ['status' => 'rejected']),
            $this->provider('Suspended Co', ['Leak Repair' => 400], ['account' => 'suspended']),
            $this->provider('Paused Co', ['Leak Repair' => 400], ['available' => false]),
            $this->provider('Archived Co', ['Leak Repair' => 400]),
        ];
        $hidden[4]->user->delete(); // archived (soft-deleted) account
        $this->provider('Visible Co', ['Leak Repair' => 400]);

        $names = $this->names();
        sort($names);
        $this->assertSame(['Santos Home Services', 'Visible Co'], $names);

        foreach ($hidden as $profile) {
            $this->resident()->getJson("/api/providers/{$profile->id}")->assertNotFound();
        }
    }

    public function test_results_never_include_contact_details_or_documents(): void
    {
        $this->provider('Visible Co', ['Leak Repair' => 400]);
        $id = ProviderProfile::firstWhere('business_name', 'Visible Co')->id;

        foreach (['/api/providers', "/api/providers/{$id}"] as $url) {
            $json = $this->resident()->getJson($url)->assertOk()->getContent();
            foreach (['@example.com', '@demo.com', '0917', '12 Secret St', 'governmentIds', 'frontUrl', 'Owner"'] as $private) {
                $this->assertStringNotContainsString($private, $json, "$url leaks $private");
            }
        }
        $this->resident()->getJson("/api/providers/{$id}")->assertJsonPath('data.ownerName', 'Test O.');
    }

    public function test_search_matches_business_owner_service_and_category_ignoring_case(): void
    {
        $this->provider('Sparkle Cleaners', ['Deep Cleaning' => 1500], ['first_name' => 'Liza', 'last_name' => 'Ramos']);

        $this->assertSame(['Sparkle Cleaners'], $this->names('?q=SPARKLE'));
        $this->assertSame(['Sparkle Cleaners'], $this->names('?q=liza ramos'));
        $this->assertSame(['Sparkle Cleaners'], $this->names('?q=deep clean'));
        $this->assertSame(['Santos Home Services'], $this->names('?q=faucet'));
        $this->assertSame(['Santos Home Services'], $this->names('?q=electrical'));
        $this->assertSame([], $this->names('?q=welding'));
    }

    public function test_filters_by_category_service_price_barangay_and_rating(): void
    {
        $this->provider('Sparkle Cleaners', ['Deep Cleaning' => 1500], ['barangay' => 'Talomo Proper', 'rating' => 4.2, 'reviews' => 3]);

        $this->assertSame(['Sparkle Cleaners', 'Santos Home Services'], $this->names('?category=house-cleaning'));
        $this->assertSame(['Santos Home Services'], $this->names('?category=plumbing'));
        $this->assertSame(['Santos Home Services'], $this->names('?service='.Service::firstWhere('name', 'Faucet Repair')->id));

        // The "starting at" price follows the filter: cheapest plumbing job is Faucet Repair at 320.
        // Leak Repair's 250 is an inspection fee, not the price of a job, so it doesn't count.
        $this->resident()->getJson('/api/providers?category=plumbing')->assertJsonPath('data.0.startingPrice', 320);
        $this->resident()->getJson('/api/providers?category=house-cleaning&min_price=350')->assertJsonPath('data.1.startingPrice', 370);
        $this->assertSame([], $this->names('?category=plumbing&min_price=330'));
        $this->assertSame(['Santos Home Services'], $this->names('?max_price=500'));

        // Only inspection-then-quote services: no "starting at" price, and price filters don't match it.
        $leak = Service::firstWhere('name', 'Leak Repair')->id;
        $this->resident()->getJson("/api/providers?service={$leak}")->assertJsonPath('data.0.startingPrice', null);
        $this->assertSame([], $this->names("?service={$leak}&max_price=1000"));

        $this->assertSame(['Sparkle Cleaners'], $this->names('?barangay='.Barangay::firstWhere('name', 'Talomo Proper')->id));
        $this->assertSame(['Sparkle Cleaners'], $this->names('?min_rating=4'));
    }

    public function test_sorting_pagination_and_summary(): void
    {
        $this->provider('Budget Fix', ['Window Cleaning' => 310], ['rating' => 3.5, 'reviews' => 10]);
        $this->provider('Premium Fix', ['Window Cleaning' => 600], ['rating' => 4.9, 'reviews' => 2]);

        $this->assertSame(['Premium Fix', 'Budget Fix', 'Santos Home Services'], $this->names());
        $this->assertSame(['Budget Fix', 'Premium Fix', 'Santos Home Services'], $this->names('?sort=reviews'));
        $this->assertSame(['Santos Home Services', 'Budget Fix', 'Premium Fix'], $this->names('?sort=price-low'));
        $this->assertSame(['Premium Fix', 'Budget Fix', 'Santos Home Services'], $this->names('?sort=price-high'));

        $this->resident()->getJson('/api/providers?per_page=2&page=2')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.totalProviders', 3)
            ->assertJsonPath('summary.averageRating', 4.2)       // (3.5 + 4.9) / 2, unrated providers ignored
            ->assertJsonPath('summary.barangaysCovered', 1);

        $this->resident()->getJson('/api/providers?sort=cheapest')->assertStatus(422);
        $this->resident()->getJson('/api/providers?min_price=500&max_price=100')->assertStatus(422);
    }

    public function test_profile_shows_services_market_prices_jobs_reviews_and_hours(): void
    {
        $santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
        $this->provider('Other Plumber', ['Leak Repair' => 350]);
        $this->provider('Pending Plumber', ['Leak Repair' => 9000], ['status' => 'pending']); // must not affect the average

        $resident = ResidentProfile::first();
        $leak = $santos->providerServices()->whereHas('service', fn ($q) => $q->where('name', 'Leak Repair'))->first();
        foreach ([[5, 'completed'], [4, 'completed'], [null, 'cancelled']] as [$stars, $status]) {
            $booking = Booking::create([
                'resident_id' => $resident->id, 'provider_service_id' => $leak->id, 'barangay_id' => $resident->barangay_id,
                'booking_date' => now()->subWeek(), 'booking_time' => '09:00', 'address' => 'x',
                'total_amount' => 370, 'status' => $status,
            ]);
            if ($stars) {
                Review::create(['booking_id' => $booking->id, 'resident_id' => $resident->id, 'rating' => $stars, 'review' => "Rated $stars"]);
            }
        }
        ProviderAvailability::create(['provider_id' => $santos->id, 'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '17:00']);
        ProviderAvailability::create(['provider_id' => $santos->id, 'day_of_week' => 0, 'start_time' => '08:00', 'end_time' => '12:00', 'is_available' => false]);

        $response = $this->resident()->getJson("/api/providers/{$santos->id}")->assertOk();
        $response->assertJsonPath('data.completedJobs', 2)
            ->assertJsonPath('data.startingPrice', 300)
            ->assertJsonPath('data.serviceAreas', ['Buhangin Proper'])
            ->assertJsonPath('data.verifications.approvedByAdmin', true)
            ->assertJsonPath('data.ratingBreakdown.5', 1)
            ->assertJsonPath('data.ratingBreakdown.4', 1)
            ->assertJsonPath('data.ratingBreakdown.1', 0)
            ->assertJsonCount(2, 'data.recentReviews')
            ->assertJsonPath('data.recentReviews.0.reviewer', 'Juan D.')
            ->assertJsonPath('data.recentReviews.0.service', 'Leak Repair')
            ->assertJsonPath('data.availability', [['dayOfWeek' => 1, 'startTime' => '08:00', 'endTime' => '17:00']]);

        $leakJson = collect($response->json('data.services'))->firstWhere('name', 'Leak Repair');
        $this->assertSame(300, (int) $leakJson['averagePrice']); // inspection fees: (250 + 350) / 2
        $this->assertSame('quote', $leakJson['pricing']);
        $this->assertSame('plumbing', $leakJson['categorySlug']);
        $this->assertSame($leak->id, $leakJson['id']);
    }

    public function test_barangay_list_is_public(): void
    {
        $this->getJson('/api/barangays')->assertOk()
            ->assertJsonCount(Barangay::count(), 'data')
            ->assertJsonStructure(['data' => [['id', 'name', 'district']]]);
    }
}
