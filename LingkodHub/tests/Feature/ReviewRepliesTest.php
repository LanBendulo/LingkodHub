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

/** Residents edit their reviews for 30 days; providers post one public reply they can change or remove. */
class ReviewRepliesTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $windowCleaning;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning 370)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
        $this->windowCleaning = $this->santos->providerServices()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->firstOrFail();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    /** A completed, confirmed Window Cleaning booking with a review from the demo resident. */
    private function reviewed(int $rating = 4, ?string $text = 'Good job, a bit late.', string $time = '10:00'): Review
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->windowCleaning->id,
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Front windows need cleaning.',
            'payment_method' => 'cash',
        ])->assertCreated()->json('data.id');

        foreach (['accept', 'start', 'complete'] as $action) {
            if ($action === 'complete') {
                $this->addAfterPhoto($id);
            }
            $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$id}/{$action}")->assertOk();
        }
        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/confirm")->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/review", ['rating' => $rating, 'review' => $text])->assertCreated();

        return Review::firstWhere('booking_id', $id);
    }

    private function edit(Review $review, array $data, string $email = 'resident@demo.com')
    {
        return $this->as($email)->putJson("/api/reviews/{$review->id}", $data);
    }

    private function reply(Review $review, ?string $text, string $email = 'provider@demo.com')
    {
        return $this->as($email)->putJson("/api/provider/reviews/{$review->id}/reply", ['reply' => $text]);
    }

    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->all();
    }

    public function test_resident_edits_their_review_and_the_provider_rating_follows(): void
    {
        $review = $this->reviewed(4);
        $this->assertSame(4.0, (float) $this->santos->fresh()->average_rating);

        $this->edit($review, ['rating' => 2, 'review' => '  The window leaks again.  '])
            ->assertOk()
            ->assertJsonPath('message', 'Your review has been updated.')
            ->assertJsonPath('data.rating', 2)
            ->assertJsonPath('data.review', 'The window leaks again.')
            ->assertJsonPath('data.canEdit', true)
            ->assertJsonPath('data.editableUntil', $review->created_at->addDays(30)->toIso8601String());

        $review->refresh();
        $this->assertNotNull($review->edited_at);
        $this->assertSame(2.0, (float) $this->santos->fresh()->average_rating);
        $this->assertSame(1, $this->santos->fresh()->total_reviews);
        $this->assertContains('review.edited', $this->kinds('provider@demo.com'));

        // The booking page and the public profile show it as edited.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$review->booking_id}")
            ->assertJsonPath('data.review.rating', 2)
            ->assertJsonPath('data.review.canEdit', true)
            ->assertJsonPath('data.review.editedAt', $review->edited_at->toIso8601String());
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")
            ->assertJsonPath('data.recentReviews.0.editedAt', $review->edited_at->toIso8601String());

        // Clearing the words is allowed; the stars stay required.
        $this->edit($review, ['rating' => 2, 'review' => '   '])->assertOk()->assertJsonPath('data.review', null);
        $this->edit($review, ['review' => 'No stars'])->assertJsonValidationErrors(['rating' => 'Please choose a star rating.']);
        $this->edit($review, ['rating' => 6])->assertJsonValidationErrors('rating');
        $this->edit($review, ['rating' => 3, 'review' => str_repeat('a', 1001)])->assertJsonValidationErrors('review');
    }

    public function test_saving_the_same_review_changes_nothing(): void
    {
        $review = $this->reviewed(5, 'Great');

        $this->edit($review, ['rating' => 5, 'review' => 'Great '])
            ->assertOk()
            ->assertJsonPath('message', 'Nothing changed in your review.')
            ->assertJsonPath('data.editedAt', null);
        $this->assertNotContains('review.edited', $this->kinds('provider@demo.com'));
    }

    public function test_reviews_lock_after_30_days(): void
    {
        $review = $this->reviewed(4);

        $this->travel(30)->days();
        $this->edit($review, ['rating' => 5])->assertOk();

        $this->travel(1)->minutes();
        $this->as('resident@demo.com')->getJson('/api/reviews')->assertJsonPath('data.0.canEdit', false);
        $this->edit($review, ['rating' => 1])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Reviews can only be edited within 30 days of posting.');
        $this->assertSame(5, $review->fresh()->rating);
    }

    public function test_only_the_author_can_edit_a_review(): void
    {
        $review = $this->reviewed(4);
        $other = User::create([
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@example.com', 'password' => Hash::make('secret123'),
            'phone' => '09171112222', 'role' => 'resident', 'status' => 'active',
        ]);
        ResidentProfile::create(['user_id' => $other->id, 'barangay_id' => Barangay::first()->id, 'address' => '1 St', 'city' => 'Davao City', 'province' => 'Davao del Sur', 'postal_code' => '8000']);

        $this->edit($review, ['rating' => 1], 'ana@example.com')->assertNotFound();
        $this->edit($review, ['rating' => 1], 'provider@demo.com')->assertForbidden();
        $this->edit($review, ['rating' => 1], 'admin@demo.com')->assertForbidden();
        $this->assertSame(4, $review->fresh()->rating);

        // Other people never see the edit window.
        $this->as('provider@demo.com')->getJson('/api/provider/reviews')
            ->assertJsonPath('data.0.canEdit', false)
            ->assertJsonPath('data.0.editableUntil', null);
    }

    public function test_provider_replies_edits_and_removes_their_reply(): void
    {
        $review = $this->reviewed(3);

        $this->reply($review, '  Sorry for the delay, traffic on J.P. Laurel.  ')
            ->assertCreated()
            ->assertJsonPath('message', 'Your reply has been posted.')
            ->assertJsonPath('data.reply.text', 'Sorry for the delay, traffic on J.P. Laurel.')
            ->assertJsonPath('data.reply.editedAt', null);
        $this->assertSame(['review.replied'], array_values(array_filter(
            $this->kinds('resident@demo.com'), fn ($kind) => str_starts_with($kind, 'review.'),
        )));

        // The resident sees it on the booking, in their list and on the public profile.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$review->booking_id}")
            ->assertJsonPath('data.review.reply.text', 'Sorry for the delay, traffic on J.P. Laurel.');
        $this->as('resident@demo.com')->getJson('/api/reviews')
            ->assertJsonPath('data.0.reply.text', 'Sorry for the delay, traffic on J.P. Laurel.');
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")
            ->assertJsonPath('data.recentReviews.0.reply.text', 'Sorry for the delay, traffic on J.P. Laurel.');

        // Editing keeps one reply, marks it edited and doesn't notify again.
        $this->reply($review, 'Sorry for the delay. Next visit is on us.')
            ->assertOk()
            ->assertJsonPath('message', 'Your reply has been updated.')
            ->assertJsonPath('data.reply.text', 'Sorry for the delay. Next visit is on us.');
        $this->assertNotNull($review->fresh()->reply_edited_at);
        $this->assertCount(1, array_filter($this->kinds('resident@demo.com'), fn ($kind) => $kind === 'review.replied'));

        $this->reply($review, 'Sorry for the delay. Next visit is on us.')->assertOk()->assertJsonPath('message', 'Nothing changed in your reply.');

        $this->as('provider@demo.com')->deleteJson("/api/provider/reviews/{$review->id}/reply")
            ->assertOk()
            ->assertJsonPath('data.reply', null);
        $this->assertNull($review->fresh()->replied_at);

        // Replying again after removing counts as a new reply.
        $this->reply($review, 'Thanks for the feedback.')->assertCreated()->assertJsonPath('data.reply.editedAt', null);
    }

    public function test_reply_rules_and_ownership(): void
    {
        $review = $this->reviewed(3);

        $this->reply($review, '   ')->assertJsonValidationErrors(['reply' => 'Write your reply first.']);
        $this->reply($review, null)->assertJsonValidationErrors(['reply' => 'Write your reply first.']);
        $this->reply($review, str_repeat('a', 1001))->assertJsonValidationErrors('reply');

        $otherUser = User::factory()->create(['role' => 'provider', 'email' => 'lim@example.com']);
        ProviderProfile::create(['user_id' => $otherUser->id, 'business_name' => 'Lim Repairs', 'verification_status' => 'approved', 'is_verified' => true]);
        $this->reply($review, 'Not my job', 'lim@example.com')->assertNotFound();
        $this->as('lim@example.com')->deleteJson("/api/provider/reviews/{$review->id}/reply")->assertNotFound();
        $this->reply($review, 'Residents cannot reply', 'resident@demo.com')->assertForbidden();
        $this->assertNull($review->fresh()->reply);
    }

    public function test_editing_a_review_keeps_the_reply_and_tells_the_provider(): void
    {
        $review = $this->reviewed(3, 'Late.');
        $this->reply($review, 'Sorry about that.')->assertCreated();

        $this->edit($review, ['rating' => 4, 'review' => 'Late, but they fixed it well.'])
            ->assertOk()
            ->assertJsonPath('data.reply.text', 'Sorry about that.');

        $notice = User::firstWhere('email', 'provider@demo.com')->notifications()->get()
            ->first(fn ($n) => $n->data['kind'] === 'review.edited');
        $this->assertSame('Review changed to 4 stars', $notice->data['title']);
        $this->assertStringEndsWith('. You may want to update your reply.', $notice->data['message']);
    }

    public function test_provider_list_counts_and_filters_reviews_without_a_reply(): void
    {
        $first = $this->reviewed(5, 'Great', '09:00');
        $this->reviewed(2, 'Bad', '14:00');
        $this->reply($first, 'Thank you!')->assertCreated();

        $this->as('provider@demo.com')->getJson('/api/provider/reviews')
            ->assertJsonPath('meta.awaitingReplyCount', 1);
        $this->as('provider@demo.com')->getJson('/api/provider/reviews?replied=no')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.rating', 2);
        $this->as('provider@demo.com')->getJson('/api/provider/reviews?replied=yes')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.reply.text', 'Thank you!');
        $this->as('provider@demo.com')->getJson('/api/provider/reviews?replied=maybe')->assertJsonValidationErrors('replied');
    }
}
