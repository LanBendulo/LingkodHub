<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * One account, two sides: a resident can add a business (reviewed like any provider application),
 * a provider can add a home address to book other providers. Each side keeps its own bookings,
 * chats and notifications; suspending the account closes both.
 * "Now" is Monday 2026-12-14 08:00 in Davao City.
 */
class AccountSidesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Maria Santos (Santos Home Services)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        Storage::fake('public');
        Storage::fake('local');
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function businessData(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Dela Cruz Fix-It',
            'business_description' => 'Small repairs around the house.',
            'business_phone' => '0917 555 0101',
            'experience_years' => 3,
            'house_no' => '12',
            'street' => 'Rizal St',
            'barangay' => 'Buhangin Proper',
            'postal_code' => '8000',
            'services' => [['service_id' => Service::firstWhere('name', 'Leak Repair')->id, 'price' => 300]],
            'id_type' => 'national-id',
            'id_front' => UploadedFile::fake()->image('front.jpg'),
            'id_back' => UploadedFile::fake()->image('back.jpg'),
            'selfie' => UploadedFile::fake()->image('selfie.png'),
            'introduction' => 'Hi, I am Juan.',
            'terms_accepted' => '1', 'id_check_consent' => '1',
        ], $overrides);
    }

    private function homeAddress(): array
    {
        return ['house_no' => '45', 'street' => 'Bonifacio St', 'barangay' => 'Buhangin Proper', 'postal_code' => '8000'];
    }

    private function book(string $email, int $providerServiceId, string $time = '10:00')
    {
        return $this->as($email)->postJson('/api/bookings', [
            'provider_service_id' => $providerServiceId,
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Please come in the morning.',
            'payment_method' => 'cash',
        ]);
    }

    /** Juan adds an approved business; Maria adds a home address. Returns [Juan's leak repair id, Santos's service id]. */
    private function bothSidesEverywhere(): array
    {
        $this->as('resident@demo.com')->post('/api/account/provider-side', $this->businessData(), ['Accept' => 'application/json'])->assertCreated();
        $juanBusiness = User::firstWhere('email', 'resident@demo.com')->providerProfile;
        $this->as('admin@demo.com')->postJson("/api/admin/providers/{$juanBusiness->id}/approve")->assertOk();
        $this->as('provider@demo.com')->postJson('/api/account/resident-side', $this->homeAddress())->assertCreated();

        $santosService = ProviderService::query()
            ->whereHas('provider', fn ($q) => $q->where('business_name', 'Santos Home Services'))
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->value('id');

        return [$juanBusiness->providerServices()->value('id'), $santosService];
    }

    public function test_a_resident_adds_a_business_that_waits_for_review(): void
    {
        $response = $this->as('resident@demo.com')->post('/api/account/provider-side', $this->businessData(), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('user.role', 'resident')
            ->assertJsonPath('user.sides', ['resident', 'provider'])
            ->assertJsonPath('user.providerStatus', 'pending');
        $this->assertStringContainsString('keep booking', $response->json('message'));

        $juan = User::firstWhere('email', 'resident@demo.com');
        $business = $juan->providerProfile;
        $this->assertSame('Dela Cruz Fix-It', $business->business_name);
        $this->assertSame('pending', $business->verification_status);
        $this->assertSame('09175550101', $business->business_phone);
        $this->assertSame(1, $business->governmentIds()->count());
        $this->assertSame(1, $business->faceVerifications()->count());
        Storage::disk('local')->assertExists($business->governmentIds()->value('front_image'));

        // Admins hear about it like any application.
        $admin = User::firstWhere('email', 'admin@demo.com');
        $this->assertSame(1, $admin->notifications()->where('data->link', 'like', '/admin/providers%')->count());

        // Both sides work; the business is not listed until approved.
        $this->as('resident@demo.com')->getJson('/api/provider/profile')->assertOk()->assertJsonPath('data.verificationStatus', 'pending');
        $this->as('resident@demo.com')->getJson('/api/resident/profile')->assertOk();
        $this->assertFalse(ProviderProfile::query()->listed()->whereKey($business->id)->exists());

        // Only once, and only from the resident side.
        $this->as('resident@demo.com')->post('/api/account/provider-side', $this->businessData(), ['Accept' => 'application/json'])->assertStatus(409);
        $this->as('provider@demo.com')->post('/api/account/provider-side', $this->businessData(), ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_the_business_form_is_checked_like_a_new_application(): void
    {
        $this->as('resident@demo.com')
            ->post('/api/account/provider-side', $this->businessData(['services' => [], 'selfie' => null]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['services', 'selfie']);
        $this->assertNull(User::firstWhere('email', 'resident@demo.com')->providerProfile);
    }

    public function test_a_provider_adds_a_home_address_to_book_services(): void
    {
        $this->as('provider@demo.com')->postJson('/api/account/resident-side', ['barangay' => 'Nowhere', 'postal_code' => '12'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['house_no', 'street', 'barangay', 'postal_code']);

        $this->as('provider@demo.com')->postJson('/api/account/resident-side', $this->homeAddress())
            ->assertCreated()
            ->assertJsonPath('user.role', 'provider')
            ->assertJsonPath('user.sides', ['provider', 'resident'])
            ->assertJsonPath('user.providerStatus', 'approved');

        $this->as('provider@demo.com')->getJson('/api/resident/profile')->assertOk()
            ->assertJsonPath('data.street', 'Bonifacio St')
            ->assertJsonPath('data.barangay', 'Buhangin Proper');
        $this->as('provider@demo.com')->getJson('/api/bookings')->assertOk();

        $this->as('provider@demo.com')->postJson('/api/account/resident-side', $this->homeAddress())->assertStatus(409);
        $this->as('resident@demo.com')->postJson('/api/account/resident-side', $this->homeAddress())->assertForbidden();
        $this->as('admin@demo.com')->postJson('/api/account/resident-side', $this->homeAddress())->assertForbidden();
    }

    public function test_nobody_books_their_own_service(): void
    {
        [$juanService] = $this->bothSidesEverywhere();
        $juanBusiness = User::firstWhere('email', 'resident@demo.com')->providerProfile;

        $this->book('resident@demo.com', $juanService)
            ->assertUnprocessable()
            ->assertJsonPath('errors.provider_service_id.0', "You can't book your own service.");

        // Not in their own search results; their own page says it is theirs.
        $ids = collect($this->as('resident@demo.com')->getJson('/api/providers')->assertOk()->json('data'))->pluck('id');
        $this->assertNotContains($juanBusiness->id, $ids);
        $this->assertContains($juanBusiness->id, collect($this->as('provider@demo.com')->getJson('/api/providers')->json('data'))->pluck('id'));
        $this->as('resident@demo.com')->getJson("/api/providers/{$juanBusiness->id}")->assertOk()->assertJsonPath('data.isMine', true);
        $this->as('provider@demo.com')->getJson("/api/providers/{$juanBusiness->id}")->assertOk()->assertJsonPath('data.isMine', false);
    }

    public function test_each_side_has_its_own_bookings_chats_and_notifications(): void
    {
        [$juanService, $santosService] = $this->bothSidesEverywhere();
        User::query()->each(fn (User $u) => $u->notifications()->delete());

        $juanBooks = $this->book('resident@demo.com', $santosService)->assertCreated()->json('data.id');
        $mariaBooks = $this->book('provider@demo.com', $juanService, '13:00')->assertCreated()->json('data.id');

        // The booking page answers for the side the viewer is on in that booking.
        $this->as('resident@demo.com')->getJson("/api/provider/bookings/{$mariaBooks}")->assertOk()->assertJsonPath('data.can.accept', true);
        $this->as('resident@demo.com')->getJson("/api/bookings/{$juanBooks}")->assertOk()->assertJsonPath('data.can.cancel', true);
        $this->as('resident@demo.com')->getJson("/api/bookings/{$mariaBooks}")->assertNotFound();

        // Chats: Maria writes on both, once as provider, once as resident.
        $this->as('provider@demo.com')->postJson("/api/bookings/{$juanBooks}/messages", ['body' => 'See you at 10.'])->assertCreated();
        $this->as('provider@demo.com')->postJson("/api/bookings/{$mariaBooks}/messages", ['body' => 'Is 1 PM okay?'])->assertCreated();

        $this->as('resident@demo.com')->getJson('/api/conversations?as=resident')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.bookingId', $juanBooks)->assertJsonPath('meta.unreadTotal', 1);
        $this->as('resident@demo.com')->getJson('/api/conversations?as=provider')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.bookingId', $mariaBooks)
            ->assertJsonPath('data.0.otherParty.role', 'resident');
        $this->as('admin@demo.com')->getJson('/api/conversations?as=provider')->assertForbidden();

        // Notifications: each side only sees what opens its own pages.
        $provider = $this->as('resident@demo.com')->getJson('/api/notifications?side=provider')->assertOk();
        $resident = $this->as('resident@demo.com')->getJson('/api/notifications?side=resident')->assertOk();
        $this->assertNotEmpty($provider->json('data'));
        $this->assertNotEmpty($resident->json('data'));
        foreach ($provider->json('data.*.link') as $link) {
            $this->assertStringStartsNotWith('/resident', (string) $link);
        }
        foreach ($resident->json('data.*.link') as $link) {
            $this->assertStringStartsNotWith('/provider', (string) $link);
        }
        $bySide = $provider->json('meta.unreadBySide');
        $this->assertSame($provider->json('meta.unreadCount') + 1, $bySide['provider']); // + Maria's unread message
        $this->assertSame($resident->json('meta.unreadCount') + 1, $bySide['resident']);

        // Reading everything on one side leaves the other side's alone.
        $this->as('resident@demo.com')->postJson('/api/notifications/read-all?side=provider')->assertOk();
        $this->as('resident@demo.com')->getJson('/api/notifications?side=provider')->assertJsonPath('meta.unreadCount', 0);
        $this->assertGreaterThan(0, $this->as('resident@demo.com')->getJson('/api/notifications?side=resident')->json('meta.unreadCount'));

        // One-sided accounts are not split.
        $this->as('admin@demo.com')->getJson('/api/notifications?side=provider')->assertOk()->assertJsonPath('meta.unreadBySide', null);
    }

    public function test_suspending_a_two_sided_account_closes_both_sides(): void
    {
        [$juanService, $santosService] = $this->bothSidesEverywhere();
        $juanBooks = $this->book('resident@demo.com', $santosService)->assertCreated()->json('data.id');
        $mariaBooks = $this->book('provider@demo.com', $juanService, '13:00')->assertCreated()->json('data.id');
        $juan = User::firstWhere('email', 'resident@demo.com');

        $this->as('admin@demo.com')->getJson("/api/admin/users/{$juan->id}")->assertOk()
            ->assertJsonPath('data.sides', ['resident', 'provider'])
            ->assertJsonPath('data.affected.cancellable', 2);

        $this->as('admin@demo.com')->postJson("/api/admin/users/{$juan->id}/suspend", ['reason' => 'Fake reviews.'])->assertOk();

        $this->assertSame(Booking::STATUS_CANCELLED, Booking::find($juanBooks)->status);
        $this->assertSame(Booking::STATUS_CANCELLED, Booking::find($mariaBooks)->status);
        $this->assertSame("The resident's account is no longer active on LingkodHub.", Booking::find($juanBooks)->cancel_reason);
        $this->assertSame('The provider is no longer available on LingkodHub.', Booking::find($mariaBooks)->cancel_reason);
        $this->assertFalse(ProviderProfile::query()->listed()->whereKey($juan->providerProfile->id)->exists());
    }

    public function test_admin_lists_count_each_side(): void
    {
        $this->bothSidesEverywhere();

        $all = $this->as('admin@demo.com')->getJson('/api/admin/users')->assertOk();
        $this->assertSame(['resident' => 2, 'provider' => 2, 'admin' => 1], $all->json('meta.roles'));
        $this->assertEqualsCanonicalizing(
            ['provider@demo.com', 'resident@demo.com'],
            collect($this->as('admin@demo.com')->getJson('/api/admin/users?role=provider')->json('data'))->pluck('email')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['provider@demo.com', 'resident@demo.com'],
            collect($this->as('admin@demo.com')->getJson('/api/admin/users?role=resident')->json('data'))->pluck('email')->all(),
        );
    }

    public function test_signing_up_and_logging_in_report_the_sides(): void
    {
        $this->postJson('/api/login', ['email' => 'provider@demo.com', 'password' => 'demo123'])->assertOk()
            ->assertJsonPath('user.sides', ['provider']);
        $this->postJson('/api/login', ['email' => 'admin@demo.com', 'password' => 'demo123'])->assertOk()
            ->assertJsonPath('user.sides', ['admin'])
            ->assertJsonPath('user.providerStatus', null);
    }
}
