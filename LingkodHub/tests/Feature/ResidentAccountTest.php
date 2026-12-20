<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The resident's own account: profile and address, photo, email and password, and the home-page overview
 * (bookings waiting on them, next booking). "Now" is Monday 2026-12-14 08:00 in Davao City.
 */
class ResidentAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function booking(string $date, string $status, string $method = 'cash', string $time = '10:00:00'): Booking
    {
        $resident = User::firstWhere('email', 'resident@demo.com');
        $ps = ProviderProfile::firstWhere('business_name', 'Santos Home Services')->providerServices()->first();
        $booking = Booking::create([
            'resident_id' => $resident->residentProfile->id, 'provider_service_id' => $ps->id,
            'barangay_id' => Barangay::firstWhere('name', 'Buhangin Proper')->id,
            'booking_date' => $date, 'booking_time' => $time, 'address' => '12 Rizal St', 'notes' => 'Test',
            'platform_fee' => 0, 'total_amount' => (float) $ps->price, 'status' => Booking::STATUS_PENDING,
        ]);
        $booking->history()->create(['status' => Booking::STATUS_PENDING, 'changed_by' => $resident->id]);
        $booking->payment()->create(['amount' => $ps->price, 'payment_method' => $method, 'status' => 'pending']);
        $path = match ($status) {
            Booking::STATUS_PENDING => [],
            Booking::STATUS_COMPLETED => [Booking::STATUS_CONFIRMED, Booking::STATUS_IN_PROGRESS, Booking::STATUS_FOR_CONFIRMATION, Booking::STATUS_COMPLETED],
            Booking::STATUS_FOR_CONFIRMATION => [Booking::STATUS_CONFIRMED, Booking::STATUS_IN_PROGRESS, Booking::STATUS_FOR_CONFIRMATION],
            default => [Booking::STATUS_CONFIRMED, ...($status === Booking::STATUS_CONFIRMED ? [] : [$status])],
        };
        foreach ($path as $step) {
            $booking->changeStatus($step, null);
        }

        return $booking->fresh();
    }

    public function test_resident_edits_profile_and_photo(): void
    {
        Storage::fake('public');

        $this->as('resident@demo.com')->getJson('/api/resident/profile')
            ->assertOk()
            ->assertJsonPath('data.houseNo', '123')
            ->assertJsonPath('data.street', 'Demo St')
            ->assertJsonPath('data.barangay', 'Buhangin Proper')
            ->assertJsonPath('data.stats.bookings', 0);

        $this->as('resident@demo.com')->putJson('/api/resident/profile', [
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'phone' => '0917 123', 'house_no' => '',
            'street' => 'Rizal St', 'barangay' => 'Nowhere', 'postal_code' => '80',
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone', 'house_no', 'barangay', 'postal_code']);

        $this->as('resident@demo.com')->putJson('/api/resident/profile', [
            'first_name' => ' Juanito ', 'last_name' => 'Dela Cruz', 'phone' => '0917 555 1234', 'house_no' => 'Blk 4 Lot 2',
            'street' => 'Rizal St', 'barangay' => 'Tigatto', 'postal_code' => '8000',
        ])->assertOk()
            ->assertJsonPath('data.firstName', 'Juanito')
            ->assertJsonPath('data.houseNo', 'Blk 4 Lot 2')
            ->assertJsonPath('data.barangay', 'Tigatto')
            ->assertJsonPath('user.name', 'Juanito Dela Cruz')
            ->assertJsonPath('user.phone', '09175551234');
        $profile = User::firstWhere('email', 'resident@demo.com')->residentProfile;
        $this->assertSame('Blk 4 Lot 2 Rizal St', $profile->address, 'address stays the two parts joined');

        $first = $this->as('resident@demo.com')->post('/api/resident/profile/photo', ['photo' => UploadedFile::fake()->image('me.png')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('message', 'Photo updated.')->json('user.profilePhoto');
        $this->assertStringStartsWith('/storage/profile-photos/', $first);
        $second = $this->as('resident@demo.com')->post('/api/resident/profile/photo', ['photo' => UploadedFile::fake()->image('me2.png')], ['Accept' => 'application/json'])
            ->assertOk()->json('user.profilePhoto');
        Storage::disk('public')->assertMissing(substr($first, strlen('/storage/')));
        Storage::disk('public')->assertExists(substr($second, strlen('/storage/')));
        $this->as('resident@demo.com')->post('/api/resident/profile/photo', ['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->as('resident@demo.com')->deleteJson('/api/resident/profile/photo')->assertOk()->assertJsonPath('user.profilePhoto', null);
        Storage::disk('public')->assertMissing(substr($second, strlen('/storage/')));

        // Providers and admins can't use the resident routes.
        $this->as('provider@demo.com')->getJson('/api/resident/profile')->assertForbidden();
    }

    public function test_email_and_password_changes_need_the_current_password(): void
    {
        $this->as('resident@demo.com')->putJson('/api/account/email', ['email' => 'juan@example.com', 'current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->as('resident@demo.com')->putJson('/api/account/email', ['email' => 'provider@demo.com', 'current_password' => 'demo123'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->as('resident@demo.com')->putJson('/api/account/email', ['email' => ' Juan@Example.com ', 'current_password' => 'demo123'])
            ->assertOk()->assertJsonPath('user.email', 'juan@example.com');
        $this->postJson('/api/login', ['email' => 'juan@example.com', 'password' => 'demo123'])->assertOk();

        $user = User::firstWhere('email', 'juan@example.com');
        $other = $user->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $mine = $user->createToken('laptop')->plainTextToken;

        $this->withToken($mine)->putJson('/api/account/password', ['current_password' => 'demo123', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->withToken($mine)->putJson('/api/account/password', ['current_password' => 'demo123', 'password' => 'demo123', 'password_confirmation' => 'demo123'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->withToken($mine)->putJson('/api/account/password', ['current_password' => 'nope', 'password' => 'NewPass2026', 'password_confirmation' => 'NewPass2026'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->withToken($mine)->putJson('/api/account/password', ['current_password' => 'demo123', 'password' => 'NewPass2026', 'password_confirmation' => 'NewPass2026'])
            ->assertOk()->assertJsonPath('message', 'Password changed. You were signed out on your other devices.');

        // This device stays signed in; the others don't.
        $this->app['auth']->forgetGuards();
        $this->withToken($mine)->getJson('/api/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => 'juan@example.com', 'password' => 'NewPass2026'])->assertOk();
    }

    public function test_overview_lists_what_needs_the_resident(): void
    {
        $this->as('resident@demo.com')->getJson('/api/resident/overview')
            ->assertOk()->assertJsonPath('needsAction', [])->assertJsonPath('next', null);

        $request = $this->booking('2026-12-20', Booking::STATUS_PENDING, 'gcash');     // nothing to do yet: not accepted
        $unpaid = $this->booking('2026-12-18', Booking::STATUS_CONFIRMED, 'gcash');    // send the payment
        $cash = $this->booking('2026-12-15', Booking::STATUS_CONFIRMED, 'cash');       // nothing to do
        $done = $this->booking('2026-12-14', Booking::STATUS_FOR_CONFIRMATION);       // confirm the job
        $this->booking('2026-12-10', Booking::STATUS_COMPLETED);                       // finished and paid in cash
        $moved = $this->booking('2026-12-16', Booking::STATUS_CONFIRMED, 'cash');      // provider asks for a new time
        $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$moved->id}/reschedule", ['date' => '2026-12-17', 'time' => '15:00'])
            ->assertOk();

        $response = $this->as('resident@demo.com')->getJson('/api/resident/overview')->assertOk();
        $this->assertSame(
            [[$done->id, 'confirm'], [$moved->id, 'reschedule'], [$unpaid->id, 'pay']],
            collect($response->json('needsAction'))->map(fn ($b) => [$b['id'], $b['action']])->all(),
        );
        $this->assertSame($done->reference(), $response->json('needsAction.0.reference'));
        // No job is under way, so the next one is the soonest accepted job.
        $response->assertJsonPath('next.id', $cash->id)->assertJsonPath('activeCount', 5);

        $cash->changeStatus(Booking::STATUS_IN_PROGRESS, null);
        $this->as('resident@demo.com')->getJson('/api/resident/overview')->assertJsonPath('next.id', $cash->id)
            ->assertJsonPath('next.status', 'in-progress');
        $this->assertNotNull($request);
    }

    public function test_overview_feeds_the_top_bar_and_home_page(): void
    {
        $this->as('resident@demo.com')->getJson('/api/resident/overview')->assertOk()
            ->assertJsonPath('upcoming', [])->assertJsonPath('unreadMessages', 0)->assertJsonPath('bookAgain', []);

        $later = $this->booking('2026-12-20', Booking::STATUS_PENDING);
        $soon = $this->booking('2026-12-15', Booking::STATUS_CONFIRMED);
        $now = $this->booking('2026-12-14', Booking::STATUS_IN_PROGRESS);
        $this->booking('2026-12-21', Booking::STATUS_CONFIRMED);                      // a fourth: not shown
        $this->booking('2026-12-01', Booking::STATUS_COMPLETED);
        $last = $this->booking('2026-12-10', Booking::STATUS_COMPLETED);

        // Two unread from the provider, one already read, and the resident's own message never counts.
        $provider = User::firstWhere('email', 'provider@demo.com');
        $resident = User::firstWhere('email', 'resident@demo.com');
        $soon->messages()->create(['sender_id' => $provider->id, 'body' => 'See you']);
        $now->messages()->create(['sender_id' => $provider->id, 'body' => 'On my way']);
        $now->messages()->create(['sender_id' => $provider->id, 'body' => 'Read', 'read_at' => now()]);
        $now->messages()->create(['sender_id' => $resident->id, 'body' => 'Thanks']);

        $response = $this->as('resident@demo.com')->getJson('/api/resident/overview')->assertOk()
            ->assertJsonPath('unreadMessages', 2)
            ->assertJsonCount(1, 'bookAgain')                                          // one provider, newest job
            ->assertJsonPath('bookAgain.0.businessName', 'Santos Home Services')
            ->assertJsonPath('bookAgain.0.lastDate', '2026-12-10')
            ->assertJsonPath('bookAgain.0.lastService', $last->providerService->service->name);
        $this->assertSame([$now->id, $soon->id, $later->id], collect($response->json('upcoming'))->pluck('id')->all());

        // A provider residents can no longer book drops out of "book again".
        ProviderProfile::firstWhere('business_name', 'Santos Home Services')->user->update(['status' => 'suspended']);
        $this->as('resident@demo.com')->getJson('/api/resident/overview')->assertJsonPath('bookAgain', []);
    }

    public function test_registration_keeps_house_number_and_street(): void
    {
        $this->post('/api/register', [
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@example.com', 'phone' => '09171112222',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'house_no' => '7', 'street' => 'Mabini St', 'barangay' => 'Tigatto', 'postal_code' => '8000',
        ], ['Accept' => 'application/json'])->assertCreated();

        $profile = User::firstWhere('email', 'ana@example.com')->residentProfile;
        $this->assertSame(['7', 'Mabini St', '7 Mabini St'], [$profile->house_no, $profile->street, $profile->address]);
    }
}
