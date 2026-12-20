<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ResidentProfile;
use App\Models\Review;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

class ReviewTest extends TestCase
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

    /** Books Window Cleaning and takes it through accept, start, complete and the resident's confirmation. */
    private function completedBooking(string $resident = 'resident@demo.com', string $time = '10:00'): Booking
    {
        $id = $this->as($resident)->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Kitchen sink is leaking.',
            'payment_method' => 'cash',
        ])->assertCreated()->json('data.id');

        foreach (['accept', 'start', 'complete'] as $action) {
            if ($action === 'complete') {
                $this->addAfterPhoto($id);
            }
            $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$id}/{$action}")->assertOk();
        }
        $this->as($resident)->postJson("/api/bookings/{$id}/confirm")->assertOk();

        return Booking::findOrFail($id);
    }

    private function review(Booking $booking, array $data, string $resident = 'resident@demo.com')
    {
        return $this->as($resident)->postJson("/api/bookings/{$booking->id}/review", $data);
    }

    public function test_resident_reviews_a_completed_booking_and_the_provider_rating_updates(): void
    {
        $booking = $this->completedBooking();

        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.review', null)
            ->assertJsonPath('data.can.review', true);

        $this->review($booking, ['rating' => 4, 'review' => '  Fixed the leak fast.  '])
            ->assertCreated()
            ->assertJsonPath('message', 'Thank you! Your review has been posted.')
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.review', 'Fixed the leak fast.')
            ->assertJsonPath('data.reviewer', 'Juan D.')
            ->assertJsonPath('data.booking.service', 'Window Cleaning')
            ->assertJsonPath('data.provider.businessName', 'Santos Home Services');

        $review = Review::firstOrFail();
        $this->assertSame(ResidentProfile::firstWhere('user_id', User::firstWhere('email', 'resident@demo.com')->id)->id, $review->resident_id);

        $this->santos->refresh();
        $this->assertSame(1, $this->santos->total_reviews);
        $this->assertEquals(4.0, (float) $this->santos->average_rating);

        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.review.rating', 4)
            ->assertJsonPath('data.can.review', false);

        // Shown on the public profile.
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")
            ->assertJsonPath('data.recentReviews.0.review', 'Fixed the leak fast.')
            ->assertJsonPath('data.recentReviews.0.reviewer', 'Juan D.');
    }

    public function test_average_covers_every_review(): void
    {
        $this->createResident('ana@example.com');
        $first = $this->completedBooking();
        $second = $this->completedBooking('ana@example.com', '13:00');

        $this->review($first, ['rating' => 5])->assertCreated()->assertJsonPath('data.review', null);
        $this->review($second, ['rating' => 2, 'review' => 'Late by an hour.'], 'ana@example.com')->assertCreated();

        $this->santos->refresh();
        $this->assertSame(2, $this->santos->total_reviews);
        $this->assertEquals(3.5, (float) $this->santos->average_rating);
    }

    public function test_review_rules(): void
    {
        $booking = $this->completedBooking();

        $this->review($booking, [])->assertJsonValidationErrors(['rating' => 'Please choose a star rating.']);
        $this->review($booking, ['rating' => 0])->assertJsonValidationErrors('rating');
        $this->review($booking, ['rating' => 6])->assertJsonValidationErrors('rating');
        $this->review($booking, ['rating' => 5, 'review' => str_repeat('a', 1001)])->assertJsonValidationErrors('review');

        $this->review($booking, ['rating' => 5])->assertCreated();
        $this->review($booking, ['rating' => 1])->assertStatus(409)
            ->assertJsonPath('message', 'You have already reviewed this booking.');
        $this->assertSame(1, Review::count());
        $this->assertEquals(5.0, (float) $this->santos->refresh()->average_rating);
    }

    public function test_only_completed_bookings_can_be_reviewed(): void
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => '2026-12-15',
            'booking_time' => '10:00',
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Leak.',
            'payment_method' => 'cash',
        ])->json('data.id');

        $this->as('resident@demo.com')->getJson("/api/bookings/{$id}")->assertJsonPath('data.can.review', false);
        $this->review(Booking::find($id), ['rating' => 5])->assertStatus(409)
            ->assertJsonPath('message', 'You can only review a booking after the job is completed.');
        $this->assertSame(0, Review::count());
    }

    public function test_only_the_booking_resident_can_review_it(): void
    {
        $booking = $this->completedBooking();
        $this->createResident('ana@example.com');

        $this->review($booking, ['rating' => 1], 'ana@example.com')->assertNotFound();
        $this->as('provider@demo.com')->postJson("/api/bookings/{$booking->id}/review", ['rating' => 5])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->postJson("/api/bookings/{$booking->id}/review", ['rating' => 5])->assertUnauthorized();
        $this->assertSame(0, Review::count());
    }

    public function test_resident_review_list_shows_bookings_waiting_for_a_review(): void
    {
        $reviewed = $this->completedBooking();
        $waiting = $this->completedBooking(time: '13:00');
        $this->review($reviewed, ['rating' => 5, 'review' => 'Great'])->assertCreated();

        $this->as('resident@demo.com')->getJson('/api/reviews')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.review', 'Great')
            ->assertJsonPath('meta.summary.totalReviews', 1)
            ->assertJsonPath('meta.summary.averageRating', 5)
            ->assertJsonPath('meta.awaitingReviewCount', 1)
            ->assertJsonPath('meta.awaitingReview.0.id', $waiting->id)
            ->assertJsonPath('meta.awaitingReview.0.service', 'Window Cleaning');

        // Another resident sees none of it.
        $this->createResident('ana@example.com');
        $this->as('ana@example.com')->getJson('/api/reviews')->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.awaitingReviewCount', 0);
        $this->as('provider@demo.com')->getJson('/api/reviews')->assertForbidden();
    }

    public function test_provider_sees_their_reviews_with_a_breakdown(): void
    {
        $this->createResident('ana@example.com');
        $this->review($this->completedBooking(), ['rating' => 5, 'review' => 'Great'])->assertCreated();
        $this->review($this->completedBooking('ana@example.com', '13:00'), ['rating' => 3, 'review' => 'Okay'], 'ana@example.com')->assertCreated();

        $this->as('provider@demo.com')->getJson('/api/provider/reviews')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.summary.totalReviews', 2)
            ->assertJsonPath('meta.summary.averageRating', 4)
            ->assertJsonPath('meta.summary.last30Days', 2)
            ->assertJsonPath('meta.summary.breakdown.5', 1)
            ->assertJsonPath('meta.summary.breakdown.3', 1)
            ->assertJsonPath('meta.summary.breakdown.1', 0);

        $this->as('provider@demo.com')->getJson('/api/provider/reviews?rating=3')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reviewer', 'Ana R.')
            ->assertJsonPath('meta.summary.totalReviews', 2);
        $this->as('provider@demo.com')->getJson('/api/provider/reviews?sort=lowest')
            ->assertJsonPath('data.0.rating', 3);
        $this->as('provider@demo.com')->getJson('/api/provider/reviews?rating=9')->assertJsonValidationErrors('rating');

        // Another provider has none.
        $other = User::create([
            'first_name' => 'Oscar', 'last_name' => 'Lim', 'email' => 'other@example.com', 'password' => Hash::make('secret123'),
            'phone' => '09173334444', 'role' => 'provider', 'status' => 'active',
        ]);
        $other->markEmailAsVerified();
        ProviderProfile::create(['user_id' => $other->id, 'business_name' => 'Lim Repairs', 'verification_status' => 'approved', 'is_verified' => true]);
        $this->as('other@example.com')->getJson('/api/provider/reviews')->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.summary.totalReviews', 0)
            ->assertJsonPath('meta.summary.averageRating', 0);
        $this->as('resident@demo.com')->getJson('/api/provider/reviews')->assertForbidden();
    }

    private function createResident(string $email): User
    {
        $user = User::create([
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $email, 'password' => Hash::make('secret123'),
            'phone' => '09171112222', 'role' => 'resident', 'status' => 'active',
        ]);
        $user->markEmailAsVerified();
        ResidentProfile::create(['user_id' => $user->id, 'barangay_id' => Barangay::first()->id, 'address' => '1 St', 'city' => 'Davao City', 'province' => 'Davao del Sur', 'postal_code' => '8000']);

        return $user;
    }
}
