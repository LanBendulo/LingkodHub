<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\ProviderAvailability;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ResidentProfile;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

class BookingFlowTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $leakRepair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning 370)
        Storage::fake('public');
        // Monday 14 Dec 2026, 8:00 AM in Davao City.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->leakRepair = ProviderService::query()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->whereHas('provider', fn ($q) => $q->where('business_name', 'Santos Home Services'))
            ->firstOrFail();
    }

    protected function tearDown(): void
    {
        // Booking photos go to the real private disk (fakes can't make signed links); remove them.
        Storage::disk('local')->delete(\App\Models\BookingImage::query()->get()->map->getRawOriginal('image_path')->all());
        parent::tearDown();
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function bookingData(array $overrides = []): array
    {
        return array_merge([
            'provider_service_id' => $this->leakRepair->id,
            'booking_date' => '2026-12-16',
            'booking_time' => '10:00',
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Kitchen sink is leaking under the basin.',
            'payment_method' => 'cash',
        ], $overrides);
    }

    private function book(array $overrides = []): Booking
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', $this->bookingData($overrides))
            ->assertCreated()->json('data.id');

        return Booking::findOrFail($id);
    }

    private function provider(string $action, Booking $booking, array $data = [])
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}", $data);
    }

    public function test_resident_books_a_service_with_photos_and_the_price_is_fixed(): void
    {
        Setting::put('platform_fee', 25);
        Setting::put('gcash_account_name', 'LingkodHub');
        Setting::put('gcash_number', '09171234567');

        $response = $this->as('resident@demo.com')->post('/api/bookings', $this->bookingData([
            'payment_method' => 'gcash',
            'images' => [UploadedFile::fake()->image('leak.jpg'), UploadedFile::fake()->image('pipe.png')],
        ]), ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('message', 'Booking request sent. The provider will confirm it soon.')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.date', '2026-12-16')
            ->assertJsonPath('data.time', '10:00')
            ->assertJsonPath('data.servicePrice', 370)
            ->assertJsonPath('data.platformFee', 25)
            ->assertJsonPath('data.totalAmount', 395)
            ->assertJsonPath('data.payment.method', 'gcash')
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.provider.businessName', 'Santos Home Services')
            ->assertJsonPath('data.provider.phone', null)          // hidden until accepted
            ->assertJsonPath('data.history.0.status', 'pending')
            ->assertJsonPath('data.can.cancel', true)
            ->assertJsonCount(2, 'data.images');
        $this->assertMatchesRegularExpression('/^BK-\d{6}$/', $response->json('data.reference'));

        // Later price changes don't affect the booking.
        $this->leakRepair->update(['price' => 999]);
        $id = $response->json('data.id');
        $this->as('resident@demo.com')->getJson("/api/bookings/{$id}")->assertJsonPath('data.totalAmount', 395);

        // Photos are private: only reachable through the signed link.
        $url = $response->json('data.images.0.url');
        $this->assertStringContainsString('signature=', $url);
        $this->get($url)->assertOk();
        $this->get(strtok($url, '?'))->assertForbidden();
    }

    public function test_provider_sees_the_address_before_accepting_and_the_phone_after(): void
    {
        $booking = $this->book();

        // A pending request: full name and street address (to judge the distance), but no phone yet.
        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.resident.name', 'Juan Dela Cruz')
            ->assertJsonPath('data.resident.phone', null)
            ->assertJsonPath('data.resident.email', null)
            ->assertJsonPath('data.address', '12 Rizal St')
            ->assertJsonPath('data.contactVisible', false)
            ->assertJsonPath('data.barangay', 'Buhangin Proper')
            ->assertJsonPath('data.notes', 'Kitchen sink is leaking under the basin.')
            ->assertJsonPath('data.can', ['accept' => true, 'decline' => true, 'start' => false, 'complete' => false, 'sendQuote' => false, 'proposePrice' => false, 'withdrawPrice' => false, 'addPhotos' => false, 'cancel' => false, 'reschedule' => false, 'respondToReschedule' => false, 'withdrawReschedule' => false, 'confirmCash' => false, 'receipt' => false, 'answerReport' => false]);
        // The resident always sees their own address.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")->assertJsonPath('data.address', '12 Rizal St');

        $this->provider('accept', $booking)->assertOk()
            ->assertJsonPath('message', 'Booking accepted.')
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.resident.name', 'Juan Dela Cruz')
            ->assertJsonPath('data.resident.phone', User::firstWhere('email', 'resident@demo.com')->phone)
            ->assertJsonPath('data.address', '12 Rizal St');

        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.provider.ownerName', 'Maria Santos')
            ->assertJsonPath('data.provider.phone', ProviderProfile::first()->business_phone ?: User::firstWhere('email', 'provider@demo.com')->phone);
    }

    public function test_full_job_from_request_to_completion(): void
    {
        $booking = $this->book(['booking_date' => '2026-12-15']);
        $this->provider('accept', $booking)->assertOk();

        // Too early to start: the job is tomorrow.
        $this->provider('start', $booking)->assertStatus(422)->assertJsonPath('message', 'You can start this job on Dec 15, 2026.');
        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")->assertJsonPath('data.can.start', false);

        $this->travelTo(CarbonImmutable::parse('2026-12-15 09:55', Booking::TIMEZONE));
        $this->provider('start', $booking)->assertOk()->assertJsonPath('data.status', 'in-progress');
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/cancel")->assertStatus(409);

        // Proof of work first.
        $this->provider('complete', $booking)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '"after" photo'));
        $this->addAfterPhoto($booking->id);
        $this->provider('complete', $booking)->assertOk()
            ->assertJsonPath('data.status', 'for-confirmation')
            ->assertJsonPath('data.payment.stage', 'cash-due')  // the provider confirms the cash separately
            ->assertJsonPath('data.can.confirmCash', true);
        $this->provider('complete', $booking)->assertStatus(409);

        // The resident confirms the job is done.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.can.confirm', true)->assertJsonPath('data.can.report', true)->assertJsonPath('data.can.review', false);
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.can.review', true)
            ->assertJsonPath('data.history.*.status', ['pending', 'confirmed', 'in-progress', 'for-confirmation', 'completed'])
            ->assertJsonPath('data.history.*.by', ['resident', 'provider', 'provider', 'provider', 'resident']);
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertStatus(409);

        $this->as('provider@demo.com')->getJson('/api/provider/bookings')->assertJsonPath('meta.completedValue', 370);

        // The directory now counts the completed job.
        $this->as('resident@demo.com')->getJson('/api/providers/'.$this->leakRepair->provider_id)
            ->assertJsonPath('data.completedJobs', 1);
    }

    public function test_declining_needs_a_reason_the_resident_can_read(): void
    {
        $booking = $this->book();

        $this->provider('decline', $booking)->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->provider('decline', $booking, ['reason' => 'Fully booked that day, sorry.'])->assertOk()
            ->assertJsonPath('data.status', 'declined');

        // Once declined, the provider no longer sees who it was or where.
        $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")
            ->assertJsonPath('data.resident.name', 'Juan D.')
            ->assertJsonPath('data.address', null);

        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.cancelReason', 'Fully booked that day, sorry.')
            ->assertJsonPath('data.payment.status', 'failed')
            ->assertJsonPath('data.provider.phone', null)
            ->assertJsonPath('data.can.cancel', false);
        $this->provider('accept', $booking)->assertStatus(409);
    }

    public function test_cancelling(): void
    {
        $pending = $this->book();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$pending->id}/cancel", ['reason' => 'Fixed it myself'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancelReason', 'Fixed it myself');

        $confirmed = $this->book(['booking_time' => '13:00']);
        $this->provider('accept', $confirmed);
        $this->provider('cancel', $confirmed)->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->provider('cancel', $confirmed, ['reason' => 'Family emergency'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->as('resident@demo.com')->getJson("/api/bookings/{$confirmed->id}")
            ->assertJsonPath('data.cancelReason', 'Family emergency')
            ->assertJsonPath('data.history.2.by', 'provider');
    }

    public function test_booking_rules(): void
    {
        $post = fn (array $overrides) => $this->as('resident@demo.com')->postJson('/api/bookings', $this->bookingData($overrides));

        $post(['booking_date' => '2026-12-13'])->assertJsonValidationErrors(['booking_date' => 'today or a later date']);
        $post(['booking_date' => '2027-06-01'])->assertJsonValidationErrors(['booking_date' => 'up to 90 days ahead']);
        $post(['booking_date' => '2026-12-14', 'booking_time' => '07:00'])->assertJsonValidationErrors(['booking_time' => 'later than now']);
        $post(['booking_time' => '22:00'])->assertJsonValidationErrors('booking_time');
        $post(['barangay' => 'Atlantis'])->assertJsonValidationErrors('barangay');
        $post(['payment_method' => 'bitcoin'])->assertJsonValidationErrors('payment_method');
        $post(['notes' => ''])->assertJsonValidationErrors('notes');
        $post(['images' => array_fill(0, 6, UploadedFile::fake()->image('x.jpg'))])->assertJsonValidationErrors('images');

        // Unavailable service (provider paused it).
        $this->leakRepair->update(['is_available' => false]);
        $post([])->assertJsonValidationErrors(['provider_service_id' => 'no longer available']);
        $this->leakRepair->update(['is_available' => true]);

        // Working hours, when the provider has set them: Wednesdays 8:00-12:00 only.
        ProviderAvailability::create(['provider_id' => $this->leakRepair->provider_id, 'day_of_week' => 3, 'start_time' => '08:00', 'end_time' => '12:00']);
        $post(['booking_time' => '14:00'])->assertJsonValidationErrors(['booking_time' => 'does not work at this time']);
        $post(['booking_date' => '2026-12-17'])->assertJsonValidationErrors(['booking_time' => 'does not work at this time']); // Thursday
        $first = $post([])->assertCreated();

        // Same request twice.
        $post([])->assertJsonValidationErrors(['booking_time' => 'already have a booking']);

        // Once accepted, the slot is taken for everyone.
        $this->provider('accept', Booking::find($first->json('data.id')))->assertOk();
        $this->createResident('ana@example.com');
        $this->as('ana@example.com')->postJson('/api/bookings', $this->bookingData())
            ->assertJsonValidationErrors(['booking_time' => 'has another job around this time']);

        $this->assertSame(1, Booking::count());
    }

    public function test_provider_cannot_accept_two_jobs_at_the_same_time(): void
    {
        $this->createResident('ana@example.com');
        $first = $this->book();
        $secondId = $this->as('ana@example.com')->postJson('/api/bookings', $this->bookingData())->assertCreated()->json('data.id');

        $this->provider('accept', $first)->assertOk();
        $this->provider('accept', Booking::find($secondId))->assertStatus(409)
            ->assertJsonPath('message', 'This overlaps your accepted job '.$first->reference().' (Dec 16, 10:00 AM to 12:00 PM). '
                .'Leave at least 30 minutes between jobs to travel. Ask the resident for another time, or decline.');
    }

    public function test_people_only_see_their_own_bookings(): void
    {
        $booking = $this->book();
        $this->createResident('ana@example.com');
        $otherProvider = $this->createProvider('other@example.com');

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/bookings')->assertUnauthorized();
        $this->as('ana@example.com')->getJson("/api/bookings/{$booking->id}")->assertNotFound();
        $this->as('ana@example.com')->postJson("/api/bookings/{$booking->id}/cancel")->assertNotFound();
        $this->as('ana@example.com')->getJson('/api/bookings')->assertJsonCount(0, 'data');

        $this->as($otherProvider->email)->getJson("/api/provider/bookings/{$booking->id}")->assertNotFound();
        $this->as($otherProvider->email)->postJson("/api/provider/bookings/{$booking->id}/accept")->assertNotFound();
        $this->as($otherProvider->email)->getJson('/api/provider/bookings')->assertJsonCount(0, 'data');

        // Wrong roles.
        $this->as('provider@demo.com')->postJson('/api/bookings', $this->bookingData())->assertForbidden();
        $this->as('resident@demo.com')->postJson("/api/provider/bookings/{$booking->id}/accept")->assertForbidden();
        $this->as('resident@demo.com')->getJson('/api/admin/bookings')->assertForbidden();

        // Admins see everything (and may cancel an active booking).
        $this->as('admin@demo.com')->getJson("/api/admin/bookings/{$booking->id}")->assertOk()
            ->assertJsonPath('data.resident.email', 'resident@demo.com')
            ->assertJsonPath('data.address', '12 Rizal St')
            ->assertJsonPath('data.can', ['cancel' => true]);
        $this->as('ana@example.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertNotFound();
        $this->as('ana@example.com')->postJson("/api/bookings/{$booking->id}/report-problem")->assertNotFound();
        $this->as('resident@demo.com')->postJson("/api/admin/bookings/{$booking->id}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_lists_filter_search_and_count(): void
    {
        $a = $this->book(['booking_date' => '2026-12-18']);
        $b = $this->book(['booking_date' => '2026-12-16', 'booking_time' => '14:00']);
        $c = $this->book(['booking_date' => '2026-12-17']);
        $this->provider('accept', $b);
        $this->provider('decline', $c, ['reason' => 'No']);

        $this->as('resident@demo.com')->getJson('/api/bookings')->assertOk()
            ->assertJsonPath('meta.counts.all', 3)
            ->assertJsonPath('meta.counts.pending', 1)
            ->assertJsonPath('meta.counts.confirmed', 1)
            ->assertJsonPath('meta.counts.declined', 1)
            ->assertJsonPath('data.*.id', [$c->id, $b->id, $a->id]);   // newest first

        $this->as('resident@demo.com')->getJson('/api/bookings?status=cancelled,declined')->assertJsonPath('data.*.id', [$c->id]);
        $this->as('resident@demo.com')->getJson('/api/bookings?sort=date')->assertJsonPath('data.*.id', [$b->id, $c->id, $a->id]);
        $this->as('resident@demo.com')->getJson('/api/bookings?q='.$a->reference())->assertJsonPath('data.*.id', [$a->id]);
        $this->as('resident@demo.com')->getJson('/api/bookings?q=window')->assertJsonCount(3, 'data');

        $this->as('provider@demo.com')->getJson('/api/provider/bookings?status=pending')->assertJsonPath('data.*.id', [$a->id]);
        $this->as('provider@demo.com')->getJson('/api/provider/bookings?q=juan')->assertJsonCount(3, 'data');
        $this->as('admin@demo.com')->getJson('/api/admin/bookings')->assertJsonPath('meta.counts.all', 3);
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

    private function createProvider(string $email): User
    {
        $user = User::create([
            'first_name' => 'Oscar', 'last_name' => 'Lim', 'email' => $email, 'password' => Hash::make('secret123'),
            'phone' => '09173334444', 'role' => 'provider', 'status' => 'active',
        ]);
        $user->markEmailAsVerified();
        ProviderProfile::create(['user_id' => $user->id, 'business_name' => 'Lim Repairs', 'verification_status' => 'approved', 'is_verified' => true]);

        return $user;
    }
}
