<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\Message;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ResidentProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $leakRepair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Maria Santos (Santos Home Services)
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

    private function book(string $time = '10:00', string $resident = 'resident@demo.com'): int
    {
        return $this->as($resident)->postJson('/api/bookings', [
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Kitchen sink is leaking.',
            'payment_method' => 'cash',
        ])->assertCreated()->json('data.id');
    }

    private function send(int $bookingId, string $body, string $email)
    {
        return $this->as($email)->postJson("/api/bookings/{$bookingId}/messages", ['body' => $body]);
    }

    private function messageNotifications(string $email)
    {
        return User::firstWhere('email', $email)->notifications()->where('data->kind', 'message.received');
    }

    public function test_resident_and_provider_chat_about_a_booking(): void
    {
        $id = $this->book();

        $this->send($id, '  Is 10 AM still okay? The leak got worse.  ', 'resident@demo.com')
            ->assertCreated()
            ->assertJsonPath('data.body', 'Is 10 AM still okay? The leak got worse.')
            ->assertJsonPath('data.mine', true)
            ->assertJsonPath('data.read', false);

        // A pending request already shows the provider the resident's full name.
        $this->as('provider@demo.com')->getJson("/api/bookings/{$id}/messages")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.mine', false)
            ->assertJsonPath('meta.canSend', true)
            ->assertJsonPath('meta.otherParty', ['role' => 'resident', 'name' => 'Juan Dela Cruz'])
            ->assertJsonPath('meta.markedRead', 1);

        $reply = $this->send($id, 'Yes, see you at 10.', 'provider@demo.com')->assertCreated()->json('data.id');

        $thread = $this->as('resident@demo.com')->getJson("/api/bookings/{$id}/messages")->assertOk()
            ->assertJsonPath('meta.otherParty', ['role' => 'provider', 'name' => 'Santos Home Services']);
        $this->assertSame([true, false], $thread->json('data.*.mine'));
        $this->assertSame(true, $thread->json('data.0.read')); // the provider has seen it

        // Polling for newer messages only.
        $this->send($id, 'Thank you!', 'resident@demo.com');
        $this->as('provider@demo.com')->getJson("/api/bookings/{$id}/messages?after={$reply}")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Thank you!');

        // After accepting, the provider sees the full name.
        $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$id}/accept")->assertOk();
        $this->as('provider@demo.com')->getJson("/api/bookings/{$id}/messages")
            ->assertJsonPath('meta.otherParty.name', 'Juan Dela Cruz');
    }

    public function test_message_notifications_are_not_stacked_and_clear_when_read(): void
    {
        $id = $this->book();

        $this->send($id, 'First question', 'resident@demo.com');
        $this->send($id, 'Second question', 'resident@demo.com');

        $notifications = $this->messageNotifications('provider@demo.com')->get();
        $this->assertCount(1, $notifications); // the newer one replaced the older
        $this->assertSame('New message from Juan Dela Cruz', $notifications[0]->data['title']);
        $this->assertSame('Second question', $notifications[0]->data['message']);
        $this->assertSame("/provider/booking/{$id}?chat=1", $notifications[0]->data['link']);
        $this->assertNull($notifications[0]->read_at);

        // Opening the chat marks the messages and the notification as read.
        $this->as('provider@demo.com')->getJson("/api/bookings/{$id}/messages")->assertJsonPath('meta.markedRead', 2);
        $this->assertNotNull($this->messageNotifications('provider@demo.com')->first()->read_at);

        $this->send($id, 'Reply', 'provider@demo.com');
        $this->as('resident@demo.com')->getJson('/api/notifications')
            ->assertJsonPath('data.0.title', 'New message from Santos Home Services')
            ->assertJsonPath('data.0.link', "/resident/bookings/{$id}?chat=1");

        // A new message after reading makes a fresh notification.
        $this->send($id, 'Third question', 'resident@demo.com');
        $this->assertSame(2, $this->messageNotifications('provider@demo.com')->count());
        $this->assertSame(1, $this->messageNotifications('provider@demo.com')->whereNull('read_at')->count());
    }

    public function test_conversation_list_with_unread_counts(): void
    {
        $this->createResident('ana@example.com');
        $first = $this->book();
        $second = $this->book('13:00', 'ana@example.com');
        $this->book('15:00'); // no messages: not listed

        $this->send($first, 'Hello from Juan', 'resident@demo.com');
        $this->send($second, 'Hello from Ana', 'ana@example.com');
        $this->send($second, 'Are you there?', 'ana@example.com');

        $this->as('provider@demo.com')->getJson('/api/conversations')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.bookingId', $second) // latest message first
            ->assertJsonPath('data.0.otherParty.name', 'Ana Reyes')
            ->assertJsonPath('data.0.unreadCount', 2)
            ->assertJsonPath('data.0.lastMessage.body', 'Are you there?')
            ->assertJsonPath('data.0.lastMessage.mine', false)
            ->assertJsonPath('data.1.unreadCount', 1)
            ->assertJsonPath('meta.unreadTotal', 3);

        $this->as('provider@demo.com')->getJson("/api/bookings/{$second}/messages");
        $this->as('provider@demo.com')->getJson('/api/conversations')
            ->assertJsonPath('data.0.unreadCount', 0)
            ->assertJsonPath('meta.unreadTotal', 1);

        $this->as('resident@demo.com')->getJson('/api/conversations')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.otherParty.name', 'Santos Home Services')
            ->assertJsonPath('data.0.lastMessage.mine', true)
            ->assertJsonPath('meta.unreadTotal', 0);
    }

    public function test_conversation_closes_when_the_booking_ends(): void
    {
        $declined = $this->book();
        $this->send($declined, 'Before declining', 'resident@demo.com')->assertCreated();
        $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$declined}/decline", ['reason' => 'Fully booked.'])->assertOk();

        $this->send($declined, 'Why?', 'resident@demo.com')->assertStatus(409)
            ->assertJsonPath('message', 'This booking was declined, so the conversation is closed.');
        $this->as('resident@demo.com')->getJson("/api/bookings/{$declined}/messages")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.canSend', false);

        // Completed jobs stay open for a week.
        $done = $this->book('13:00');
        foreach (['accept', 'start', 'complete'] as $action) {
            if ($action === 'complete') {
                $this->addAfterPhoto($done);
            }
            $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$done}/{$action}")->assertOk();
        }
        $this->as('resident@demo.com')->postJson("/api/bookings/{$done}/confirm")->assertOk();
        $this->send($done, 'Thanks, all fixed!', 'resident@demo.com')->assertCreated();

        $this->travel(8)->days();
        $this->send($done, 'Leak is back', 'resident@demo.com')->assertStatus(409)
            ->assertJsonPath('message', 'Messaging closes 7 days after the job is completed.');
    }

    public function test_only_the_two_people_in_the_booking_can_chat(): void
    {
        $id = $this->book();
        $this->createResident('ana@example.com');
        $other = User::create([
            'first_name' => 'Oscar', 'last_name' => 'Lim', 'email' => 'other@example.com', 'password' => Hash::make('secret123'),
            'phone' => '09173334444', 'role' => 'provider', 'status' => 'active',
        ]);
        $other->markEmailAsVerified();
        ProviderProfile::create(['user_id' => $other->id, 'business_name' => 'Lim Repairs', 'verification_status' => 'approved', 'is_verified' => true]);

        foreach (['ana@example.com', 'other@example.com'] as $email) {
            $this->as($email)->getJson("/api/bookings/{$id}/messages")->assertNotFound();
            $this->send($id, 'Hi', $email)->assertNotFound();
        }
        $this->as('admin@demo.com')->getJson("/api/bookings/{$id}/messages")->assertForbidden();
        $this->as('admin@demo.com')->getJson('/api/conversations')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson("/api/bookings/{$id}/messages")->assertUnauthorized();

        $this->send($id, '   ', 'resident@demo.com')->assertStatus(422);
        $this->send($id, str_repeat('a', 1001), 'resident@demo.com')->assertJsonValidationErrors(['body' => '1000 characters']);
        $this->assertSame(0, Message::count());
    }

    public function test_provider_profile_says_which_booking_to_message_about(): void
    {
        $profileId = $this->leakRepair->provider_id;
        $this->as('resident@demo.com')->getJson("/api/providers/{$profileId}")->assertJsonPath('data.messageBookingId', null);

        $id = $this->book();
        $this->as('resident@demo.com')->getJson("/api/providers/{$profileId}")->assertJsonPath('data.messageBookingId', $id);

        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/cancel")->assertOk();
        $this->as('resident@demo.com')->getJson("/api/providers/{$profileId}")->assertJsonPath('data.messageBookingId', null);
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
