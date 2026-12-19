<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\MessageImage;
use App\Models\ProviderService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Photos in booking chats (up to 3 per message, private, still viewable after the chat closes) and admins reading
 * any booking's chat (read only, every opening logged).
 */
class MessagePhotosTest extends TestCase
{
    use RefreshDatabase;

    private ProviderService $window;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        $this->window = ProviderService::query()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->whereHas('provider', fn ($q) => $q->where('business_name', 'Santos Home Services'))
            ->firstOrFail();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function book(): int
    {
        return $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->window->id,
            'booking_date' => '2026-12-15',
            'booking_time' => '10:00',
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Second floor windows.',
            'payment_method' => 'cash',
        ])->assertCreated()->json('data.id');
    }

    private function send(int $id, array $data, string $email = 'resident@demo.com')
    {
        return $this->as($email)->post("/api/bookings/{$id}/messages", $data, ['Accept' => 'application/json']);
    }

    private function photo(string $name = 'window.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 800, 600);
    }

    public function test_messages_can_carry_photos(): void
    {
        $id = $this->book();

        $this->send($id, [])->assertUnprocessable()->assertJsonValidationErrors(['body' => 'Type a message or add a photo.']);
        $this->send($id, ['body' => '   '])->assertUnprocessable()->assertJsonValidationErrors(['body' => 'Type a message or add a photo.']);
        $this->send($id, ['images' => [$this->photo(), $this->photo(), $this->photo(), $this->photo()]])->assertUnprocessable()
            ->assertJsonValidationErrors(['images' => 'You can send up to 3 photos in one message.']);
        $this->send($id, ['images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])->assertUnprocessable()
            ->assertJsonValidationErrors(['images.0' => 'Photos must be images (JPG, PNG or WebP).']);
        $this->send($id, ['images' => [UploadedFile::fake()->image('big.jpg')->size(6000)]])->assertUnprocessable()
            ->assertJsonValidationErrors(['images.0' => 'Each photo must be 5 MB or smaller.']);

        // Photos only, then photos with a caption.
        $only = $this->send($id, ['images' => [$this->photo()]])->assertCreated()
            ->assertJsonPath('data.body', null)->assertJsonCount(1, 'data.images');
        $this->send($id, ['body' => 'These two are the stuck ones.', 'images' => [$this->photo(), $this->photo()]])->assertCreated()
            ->assertJsonPath('data.body', 'These two are the stuck ones.')->assertJsonCount(2, 'data.images');

        // Stored privately; the link expires and stays the same between reloads (so the chat doesn't download again).
        $paths = MessageImage::query()->get()->map->getRawOriginal('image_path');
        $this->assertCount(3, $paths);
        $paths->each(fn ($path) => Storage::disk('local')->assertExists($path));
        $this->assertStringStartsWith('message-images/', $paths[0]);
        $url = $only->json('data.images.0.url');
        $this->assertStringContainsString('expiration=', $url);
        $this->assertStringNotContainsString('storage/app', $url);

        $thread = $this->as('provider@demo.com')->getJson("/api/bookings/{$id}/messages")->assertOk()
            ->assertJsonPath('meta.maxPhotos', 3);
        $this->assertSame($url, $thread->json('data.0.images.0.url'));
        $this->assertSame([1, 2], array_map('count', array_column($thread->json('data'), 'images')));

        // Lists and notifications describe a photo-only message.
        $notification = User::firstWhere('email', 'provider@demo.com')->notifications()->where('data->kind', 'message.received')->first();
        $this->assertSame('These two are the stuck ones.', $notification->data['message']);
        $this->send($id, ['images' => [$this->photo(), $this->photo()]], 'provider@demo.com')->assertCreated();
        $this->as('resident@demo.com')->getJson('/api/conversations')->assertOk()
            ->assertJsonPath('data.0.lastMessage.body', 'Sent 2 photos')
            ->assertJsonPath('data.0.lastMessage.photos', 2);

        // Admins can't send (they read through their own pages).
        $this->send($id, ['images' => [$this->photo()]], 'admin@demo.com')->assertForbidden();
    }

    public function test_photos_stay_viewable_after_the_chat_closes(): void
    {
        $id = $this->book();
        $this->send($id, ['body' => 'Here is the window.', 'images' => [$this->photo()]])->assertCreated();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/cancel")->assertOk();

        $this->send($id, ['images' => [$this->photo()]])->assertStatus(409);
        $this->assertSame(1, MessageImage::count()); // nothing stored for the refused message
        $this->as('provider@demo.com')->getJson("/api/bookings/{$id}/messages")->assertOk()
            ->assertJsonPath('meta.canSend', false)
            ->assertJsonCount(1, 'data.0.images');
    }

    public function test_admins_read_any_chat_and_each_opening_is_logged(): void
    {
        $id = $this->book();
        $this->send($id, ['body' => 'Is 10 AM okay?'])->assertCreated();
        $this->send($id, ['body' => 'Yes, see you.', 'images' => [$this->photo()]], 'provider@demo.com')->assertCreated();

        $this->as('resident@demo.com')->getJson("/api/admin/bookings/{$id}/messages")->assertForbidden();
        $this->as('provider@demo.com')->getJson("/api/admin/bookings/{$id}/messages")->assertForbidden();

        $reference = Booking::findOrFail($id)->reference();
        $this->as('admin@demo.com')->getJson("/api/admin/bookings/{$id}/messages")->assertOk()
            ->assertJsonPath('data.0.from', 'resident')
            ->assertJsonPath('data.0.body', 'Is 10 AM okay?')
            ->assertJsonPath('data.1.from', 'provider')
            ->assertJsonCount(1, 'data.1.images')
            ->assertJsonPath('meta.reference', $reference)
            ->assertJsonPath('meta.provider', 'Santos Home Services')
            ->assertJsonPath('meta.resident', 'Juan Dela Cruz')
            ->assertJsonPath('meta.total', 2);
        $this->as('admin@demo.com')->getJson("/api/admin/bookings/{$id}/messages")->assertOk();

        $this->assertDatabaseCount('activity_logs', 2);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'chat.viewed',
            'user_id' => User::firstWhere('email', 'admin@demo.com')->id,
            'description' => "Read the chat of {$reference} (Booking Monitoring).",
        ]);

        // Reading as an admin doesn't mark anything as read for the people in the chat.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$id}/messages")->assertOk()->assertJsonPath('meta.markedRead', 1);

        // Admins can't post.
        $this->as('admin@demo.com')->postJson("/api/bookings/{$id}/messages", ['body' => 'Hello'])->assertForbidden();
    }
}
