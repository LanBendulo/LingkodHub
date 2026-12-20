<?php

namespace Tests\Feature;

use App\Notifications\VerifyEmailNotification;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\BarangaySeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegisterProviderApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BarangaySeeder::class, ServiceCatalogSeeder::class]);
        Storage::fake('public');
        Storage::fake('local');
    }

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Pedro',
            'last_name' => 'Garcia',
            'email' => 'Pedro@Example.com',
            'phone' => '0917 555 0000',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'business_name' => 'Garcia Plumbing',
            'business_description' => 'Fast and reliable plumbing.',
            'business_phone' => '09175550001',
            'experience_years' => 5,
            'house_no' => '7',
            'street' => 'Mabini St',
            'barangay' => 'Buhangin Proper',
            'postal_code' => '8000',
            'services' => [
                ['service_id' => Service::firstWhere('name', 'Leak Repair')->id, 'price' => 250],
                ['service_id' => Service::firstWhere('name', 'Drain Cleaning')->id, 'price' => 950],
            ],
            'id_type' => 'national-id',
            'id_front' => UploadedFile::fake()->image('front.jpg'),
            'id_back' => UploadedFile::fake()->image('back.jpg'),
            'selfie' => UploadedFile::fake()->image('selfie.png'),
            'logo' => UploadedFile::fake()->image('logo.png'),
            'introduction' => 'Hi, I am Pedro.',
            'terms_accepted' => '1', 'id_check_consent' => '1',
        ], $overrides);
    }

    private function register(array $data)
    {
        return $this->post('/api/register/provider', $data, ['Accept' => 'application/json']);
    }

    public function test_provider_registration_creates_a_pending_application(): void
    {
        Notification::fake([VerifyEmailNotification::class]);
        $this->register($this->validData())
            ->assertCreated()
            ->assertJsonPath('verificationStatus', 'pending')
            ->assertJsonMissingPath('token'); // providers log in themselves afterwards

        $user = User::firstWhere('email', 'pedro@example.com');
        $this->assertSame('provider', $user->role);
        $this->assertSame('09175550000', $user->phone);

        $provider = ProviderProfile::with(['providerServices.service', 'serviceAreas', 'applications', 'governmentIds', 'faceVerifications', 'barangay'])
            ->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('Garcia Plumbing', $provider->business_name);
        $this->assertSame('pending', $provider->verification_status);
        $this->assertNotNull($provider->id_check_consent_at); // agreed to the automatic ID check
        // The "confirm your email" link: an admin can approve the business only after it is opened.
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmailNotification::class, fn ($n) => $n->reason === VerifyEmailNotification::SIGNUP);
        $this->assertFalse($provider->is_verified);
        $this->assertSame('Buhangin Proper', $provider->barangay->name);
        $this->assertSame('7 Mabini St', $provider->address);
        $this->assertEqualsCanonicalizing(
            ['Leak Repair' => '250.00', 'Drain Cleaning' => '950.00'],
            $provider->providerServices->mapWithKeys(fn ($ps) => [$ps->service->name => $ps->price])->all(),
        );
        $this->assertSame(['Buhangin Proper'], $provider->serviceAreas->pluck('name')->all());
        $this->assertSame('pending', $provider->applications->sole()->application_status);

        // IDs and selfie are private; the logo is public.
        $id = $provider->governmentIds->sole();
        Storage::disk('local')->assertExists([$id->front_image, $id->back_image]);
        Storage::disk('local')->assertExists($provider->faceVerifications->sole()->selfie_image);
        Storage::disk('public')->assertExists($provider->logo);
        Storage::disk('public')->assertMissing($id->front_image);
    }

    public function test_registration_is_refused_while_sign_ups_are_closed(): void
    {
        Setting::put('provider_signups_open', '0');
        $this->getJson('/api/platform')->assertOk()->assertJsonPath('data.providerSignupsOpen', false);

        $this->register($this->validData())->assertForbidden()
            ->assertJsonPath('message', 'Provider sign-ups are closed for now. Please check back later.');
        $this->assertFalse(User::where('email', 'pedro@example.com')->exists());
        $this->assertEmpty(Storage::disk('local')->allFiles());

        Setting::put('provider_signups_open', '1');
        $this->register($this->validData())->assertCreated();
    }

    public function test_pending_provider_can_log_in_and_see_their_status(): void
    {
        $this->register($this->validData())->assertCreated();

        $token = $this->postJson('/api/login', ['email' => 'pedro@example.com', 'password' => 'secret123'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/provider/profile')
            ->assertOk()
            ->assertJsonPath('data.verificationStatus', 'pending')
            ->assertJsonPath('data.application.status', 'pending')
            ->assertJsonCount(2, 'data.services');
    }

    public function test_logo_and_photo_are_optional(): void
    {
        $data = $this->validData();
        unset($data['logo'], $data['profile_photo']);

        $this->register($data)->assertCreated();
        $this->assertNull(ProviderProfile::first()->logo);
    }

    public function test_selfie_is_required(): void
    {
        $data = $this->validData();
        unset($data['selfie']);

        $this->register($data)
            ->assertStatus(422)
            ->assertJsonPath('errors.selfie.0', 'Please take a selfie holding your ID.');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_ids_services_and_terms_are_rejected(): void
    {
        $data = $this->validData(['services' => [], 'terms_accepted' => '0', 'id_check_consent' => '0', 'id_type' => 'library-card']);
        unset($data['id_front'], $data['id_back']);

        $this->register($data)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['services', 'terms_accepted', 'id_check_consent', 'id_type', 'id_front', 'id_back']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_service_prices_must_be_positive_and_services_must_exist(): void
    {
        $this->register($this->validData(['services' => [
            ['service_id' => Service::first()->id, 'price' => 0],
            ['service_id' => 999999, 'price' => 300],
        ]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['services.0.price', 'services.1.service_id']);
    }

    public function test_prices_must_be_inside_the_catalog_range(): void
    {
        $leak = Service::firstWhere('name', 'Leak Repair')->id;     // inspection fee ₱150 to ₱350
        $drain = Service::firstWhere('name', 'Drain Cleaning')->id; // price ₱600 to ₱2,900

        $this->register($this->validData(['services' => [
            ['service_id' => $leak, 'price' => 400],
            ['service_id' => $drain, 'price' => 300],
        ]]))->assertStatus(422)
            ->assertJsonValidationErrors([
                'services.0.price' => 'The inspection fee for Leak Repair must be between ₱150 and ₱350.',
                'services.1.price' => 'The price for Drain Cleaning must be between ₱600 and ₱2,900.',
            ]);
        $this->assertNull(User::firstWhere('email', 'pedro@example.com'));
    }

    public function test_inactive_services_cannot_be_offered(): void
    {
        $service = Service::first();
        $service->update(['is_active' => false]);

        $this->register($this->validData(['services' => [['service_id' => $service->id, 'price' => 300]]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('services.0.service_id');
    }

    public function test_non_image_uploads_are_rejected(): void
    {
        $this->register($this->validData(['id_front' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf')]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('id_front');
    }

    public function test_nothing_is_left_behind_when_registration_fails(): void
    {
        // Force a failure inside the transaction, after the files were stored
        // (e.g. a database error), and check that everything is rolled back.
        User::created(function (User $user) {
            if ($user->email === 'pedro@example.com') {
                throw new \RuntimeException('boom');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->register($this->validData());
            $this->fail('Expected the registration to fail.');
        } catch (\RuntimeException) {
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('provider_profiles', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles());
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_email_already_used_by_a_resident_is_rejected(): void
    {
        User::factory()->create(['email' => 'pedro@example.com']);

        $this->register($this->validData())
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }
}
