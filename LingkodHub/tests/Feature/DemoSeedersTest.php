<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationEmail;
use App\Models\Barangay;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\Message;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderRequest;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\CleanStartSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoSeedersTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_ENV = [
        'ADMIN_FIRST_NAME' => 'Rosa',
        'ADMIN_LAST_NAME' => 'Lim',
        'ADMIN_EMAIL' => 'rosa.admin@example.com',
        'ADMIN_PHONE' => '09175550000',
        'ADMIN_PASSWORD' => 'a-strong-pass',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_demo_data_fills_every_step_of_a_booking(): void
    {
        Queue::fake();
        Mail::fake();
        $this->seed(DemoDataSeeder::class); // runs the base seeders first on an empty database

        // The demo addresses aren't real: building the demo emails nobody, and the accounts never get notification emails.
        Queue::assertNotPushed(SendNotificationEmail::class);
        Mail::assertNothingSent();
        $this->assertSame(0, User::where('email_notifications', true)->count());

        $this->assertSame(11, User::count());
        $this->assertSame(5, ProviderProfile::where('verification_status', 'approved')->count());
        $this->assertSame(1, ProviderProfile::where('verification_status', 'pending')->count());

        $statuses = Booking::pluck('status')->countBy();
        foreach (['pending', 'confirmed', 'in-progress', 'for-confirmation', 'completed', 'cancelled', 'declined', 'disputed'] as $status) {
            $this->assertGreaterThan(0, $statuses[$status] ?? 0, "No {$status} booking.");
        }

        // Juan's home page has something in every section.
        $juan = User::where('email', 'resident@demo.com')->first();
        $overview = $this->actingAs($juan)->getJson('/api/resident/overview')->assertOk()->json();
        $this->assertNotEmpty($overview['upcoming']);
        $this->assertNotEmpty($overview['bookAgain']);
        $this->assertGreaterThan(0, $overview['unreadMessages']);

        // Every finished job has its own "after" photo on the private disk.
        $finished = Booking::whereIn('status', ['for-confirmation', 'completed', 'disputed'])->with('images')->get();
        foreach ($finished as $booking) {
            $this->assertCount(1, $booking->images);
            Storage::disk('local')->assertExists($booking->images[0]->image_path);
        }
        $this->assertSame($finished->count(), $finished->pluck('images.0.image_path')->unique()->count());

        $this->assertSame(6, Review::count());
        $this->assertSame(1, BookingDispute::count());
        $this->assertSame(1, ProviderRequest::where('status', ProviderRequest::PENDING)->count());
        $this->assertSame(1, Payment::forVerification()->count());
        $this->assertGreaterThan(0, Message::whereNull('read_at')->count());

        // Ratings match the reviews.
        $santos = ProviderProfile::where('business_name', 'Santos Home Services')->first();
        $this->assertSame(3, $santos->total_reviews);
        $this->assertEqualsWithDelta(4.67, (float) $santos->average_rating, 0.01);

        // The new accounts sign in with the demo password.
        $this->postJson('/api/login', ['email' => 'ana.reyes@demo.com', 'password' => 'demo123'])->assertOk();
    }

    public function test_demo_data_is_added_only_once(): void
    {
        $this->seed(DemoDataSeeder::class);
        $bookings = Booking::count();

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($bookings, Booking::count());
        $this->assertSame(11, User::count());
    }

    public function test_clean_start_has_the_catalog_and_only_your_admin(): void
    {
        $this->withAdminEnv(fn () => $this->seed(CleanStartSeeder::class));

        $this->assertGreaterThan(100, Barangay::count());
        $this->assertGreaterThan(30, Service::count());
        $admin = User::sole();
        $this->assertSame('rosa.admin@example.com', $admin->email);
        $this->assertSame('admin', $admin->role);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue($admin->wantsNotificationEmails()); // a real admin gets the emails
        $this->assertDatabaseMissing('users', ['email' => 'resident@demo.com']);

        $this->postJson('/api/login', ['email' => 'rosa.admin@example.com', 'password' => 'a-strong-pass'])->assertOk();
    }

    public function test_clean_start_asks_for_the_admin_in_a_terminal(): void
    {
        $this->artisan('db:seed', ['--class' => CleanStartSeeder::class])
            ->expectsQuestion('First name', 'Rosa')
            ->expectsQuestion('Last name', 'Lim')
            ->expectsQuestion('Email', 'not-an-email')
            ->expectsOutputToContain('valid email')
            ->expectsQuestion('Email', 'rosa.admin@example.com')
            ->expectsQuestion('Mobile number', '09175550000')
            ->expectsQuestion('Password (at least 8 characters)', 'a-strong-pass')
            ->expectsQuestion('Type the password again', 'a-different-pass')
            ->expectsOutputToContain('different')
            ->expectsQuestion('Password (at least 8 characters)', 'a-strong-pass')
            ->expectsQuestion('Type the password again', 'a-strong-pass')
            ->assertSuccessful();

        $this->assertSame('rosa.admin@example.com', User::sole()->email);
        $this->postJson('/api/login', ['email' => 'rosa.admin@example.com', 'password' => 'a-strong-pass'])->assertOk();
    }

    public function test_clean_start_refuses_a_database_that_has_accounts(): void
    {
        $this->seed(); // the demo accounts

        $this->expectExceptionMessage('already has accounts');
        $this->withAdminEnv(fn () => $this->seed(CleanStartSeeder::class));
    }

    public function test_clean_start_needs_valid_admin_details(): void
    {
        $this->expectExceptionMessage('ADMIN_PASSWORD');
        $this->withAdminEnv(fn () => $this->seed(CleanStartSeeder::class), ['ADMIN_PASSWORD' => 'short']);
    }

    private function withAdminEnv(callable $fn, array $overrides = []): void
    {
        $values = array_merge(self::ADMIN_ENV, $overrides);
        foreach ($values as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        try {
            $fn();
        } finally {
            foreach (array_keys($values) as $key) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            }
        }
    }
}
