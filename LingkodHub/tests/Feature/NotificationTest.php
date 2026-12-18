<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $leakRepair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning 370)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->leakRepair = ProviderService::query()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->whereHas('provider', fn ($q) => $q->where('business_name', 'Santos Home Services'))
            ->firstOrFail();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function book(string $time = '10:00'): int
    {
        return $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Kitchen sink is leaking.',
            'payment_method' => 'cash',
        ])->assertCreated()->json('data.id');
    }

    private function provider(string $action, int $id, array $data = [])
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$id}/{$action}", $data)->assertOk();
    }

    public function test_each_side_is_told_about_every_booking_step(): void
    {
        $id = $this->book();

        $this->as('provider@demo.com')->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('meta.unreadCount', 1)
            ->assertJsonPath('data.0.kind', 'booking.requested')
            ->assertJsonPath('data.0.title', 'New booking request')
            ->assertJsonPath('data.0.message', 'Juan D. requested Window Cleaning on Dec 14 at 10:00 AM.')
            ->assertJsonPath('data.0.link', "/provider/booking/{$id}")
            ->assertJsonPath('data.0.read', false);
        $this->as('resident@demo.com')->getJson('/api/notifications')->assertJsonCount(0, 'data');

        $this->provider('accept', $id);
        $this->provider('start', $id);
        $this->addAfterPhoto($id);
        $this->provider('complete', $id);

        $this->as('resident@demo.com')->getJson('/api/notifications')
            ->assertJsonPath('meta.unreadCount', 3)
            ->assertJsonPath('data.*.kind', ['booking.completed', 'booking.started', 'booking.accepted'])
            ->assertJsonPath('data.2.message', 'Santos Home Services accepted your Window Cleaning booking on Dec 14 at 10:00 AM.')
            ->assertJsonPath('data.0.link', "/resident/bookings/{$id}");
        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/confirm")->assertOk();

        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/review", ['rating' => 4, 'review' => 'Quick and tidy.'])->assertCreated();
        $this->as('provider@demo.com')->getJson('/api/notifications')
            ->assertJsonPath('meta.unreadCount', 3)
            ->assertJsonPath('data.1.kind', 'booking.confirmed')
            ->assertJsonPath('data.1.message', 'Juan D. confirmed that Window Cleaning on Dec 14 at 10:00 AM is done.')
            ->assertJsonPath('data.0.title', 'New 4-star review')
            ->assertJsonPath('data.0.message', 'Juan D. rated your Window Cleaning 4/5: “Quick and tidy.”')
            ->assertJsonPath('data.0.link', '/provider/reviews');
    }

    public function test_declines_and_cancellations_include_the_reason(): void
    {
        $declined = $this->book();
        $this->provider('decline', $declined, ['reason' => 'Fully booked that day.']);

        $cancelledByProvider = $this->book('13:00');
        $this->provider('accept', $cancelledByProvider);
        $this->provider('cancel', $cancelledByProvider, ['reason' => 'Family emergency.']);

        $this->as('resident@demo.com')->getJson('/api/notifications')
            ->assertJsonPath('data.0.title', 'Booking cancelled by provider')
            ->assertJsonPath('data.0.message', 'Santos Home Services cancelled your Window Cleaning on Dec 14 at 1:00 PM. Reason: Family emergency.')
            ->assertJsonPath('data.2.title', 'Booking declined')
            ->assertJsonPath('data.2.message', 'Santos Home Services declined your Window Cleaning request. Reason: Fully booked that day.');

        $cancelledByResident = $this->book('15:00');
        $this->as('resident@demo.com')->postJson("/api/bookings/{$cancelledByResident}/cancel", ['reason' => 'Fixed it myself.'])->assertOk();
        $this->as('provider@demo.com')->getJson('/api/notifications')
            ->assertJsonPath('data.0.kind', 'booking.cancelled-by-resident')
            ->assertJsonPath('data.0.message', 'Juan D. cancelled Window Cleaning on Dec 14 at 3:00 PM. Reason: Fixed it myself.');
    }

    public function test_marking_notifications_as_read(): void
    {
        $first = $this->book();
        $this->book('13:00');
        $this->book('15:00');

        $list = $this->as('provider@demo.com')->getJson('/api/notifications')->assertJsonPath('meta.unreadCount', 3);
        $id = $list->json('data.2.id');

        $this->as('provider@demo.com')->postJson("/api/notifications/{$id}/read")->assertOk()
            ->assertJsonPath('data.read', true)
            ->assertJsonPath('meta.unreadCount', 2);
        $this->as('provider@demo.com')->getJson('/api/notifications?filter=unread')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->as('provider@demo.com')->postJson('/api/notifications/read-all')->assertOk()
            ->assertJsonPath('message', 'All notifications marked as read.')
            ->assertJsonPath('meta.unreadCount', 0);
        $this->as('provider@demo.com')->getJson('/api/notifications')
            ->assertJsonPath('meta.unreadCount', 0)
            ->assertJsonCount(3, 'data');
        $this->as('provider@demo.com')->postJson('/api/notifications/read-all')
            ->assertJsonPath('message', 'You have no unread notifications.');

        $this->as('provider@demo.com')->getJson('/api/notifications?per_page=2')
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.lastPage', 2);
        $this->as('provider@demo.com')->getJson('/api/notifications?filter=bogus')->assertJsonValidationErrors('filter');
        $this->assertNotNull($first);
    }

    public function test_people_only_see_their_own_notifications(): void
    {
        $this->book();
        $id = $this->as('provider@demo.com')->getJson('/api/notifications')->json('data.0.id');

        $this->as('resident@demo.com')->postJson("/api/notifications/{$id}/read")->assertNotFound();
        $this->as('admin@demo.com')->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->as('provider@demo.com')->getJson('/api/notifications')->assertJsonPath('data.0.read', false);

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/notifications')->assertUnauthorized();
    }
}
