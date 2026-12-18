<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

/** The landing page's real figures and latest reviews (GET /api/highlights, public). */
class HighlightsTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $leakRepair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->leakRepair = ProviderProfile::firstWhere('business_name', 'Santos Home Services')->providerServices()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->firstOrFail();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function reviewedBooking(string $time, int $rating, ?string $text): Booking
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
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
        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/confirm")->assertOk();
        $this->as('resident@demo.com')
            ->postJson("/api/bookings/{$id}/review", array_filter(['rating' => $rating, 'review' => $text]))
            ->assertCreated();

        return Booking::findOrFail($id);
    }

    private function highlights()
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => ''])->getJson('/api/highlights')->assertOk();
    }

    public function test_figures_are_real_and_empty_when_nothing_has_happened(): void
    {
        $listed = ProviderProfile::query()->listed()->count();

        $this->highlights()
            ->assertJsonPath('data.providers', $listed)
            ->assertJsonPath('data.completedJobs', 0)
            ->assertJsonPath('data.rating.average', null)
            ->assertJsonPath('data.rating.count', 0)
            ->assertJsonCount(0, 'data.reviews');
    }

    public function test_latest_written_reviews_are_shown_without_personal_details(): void
    {
        $this->reviewedBooking('09:00', 5, 'Fixed the leak fast.');
        $this->reviewedBooking('13:00', 4, null); // no text: counted in the rating, not quoted

        $response = $this->highlights()
            ->assertJsonPath('data.completedJobs', 2)
            ->assertJsonPath('data.rating.average', 4.5)
            ->assertJsonPath('data.rating.count', 2)
            ->assertJsonCount(1, 'data.reviews')
            ->assertJsonPath('data.reviews.0.review', 'Fixed the leak fast.')
            ->assertJsonPath('data.reviews.0.reviewer', 'Juan D.')
            ->assertJsonPath('data.reviews.0.service', 'Window Cleaning')
            ->assertJsonPath('data.reviews.0.provider', 'Santos Home Services');

        $this->assertStringNotContainsString('@', $response->getContent());
        $this->assertStringNotContainsString('Dela Cruz', $response->getContent());
    }

    public function test_reviews_of_providers_who_are_no_longer_listed_are_left_out(): void
    {
        $this->reviewedBooking('09:00', 5, 'Fixed the leak fast.');
        $listed = ProviderProfile::query()->listed()->count();

        ProviderProfile::firstWhere('business_name', 'Santos Home Services')->update(['verification_status' => 'rejected']);

        $this->highlights()
            ->assertJsonPath('data.providers', $listed - 1)
            ->assertJsonCount(0, 'data.reviews');
    }
}
