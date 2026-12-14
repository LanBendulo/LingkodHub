<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\BarangaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegisterResidentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BarangaySeeder::class);
        Storage::fake('public');
    }

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'email' => 'Ana.Reyes@Example.com',
            'phone' => '0917 123 4567',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'house_no' => '12',
            'street' => 'Rizal St',
            'barangay' => 'Buhangin Proper',
            'postal_code' => '8000',
        ], $overrides);
    }

    public function test_resident_can_register_and_is_logged_in(): void
    {
        $response = $this->postJson('/api/register', $this->validData());

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']])
            ->assertJsonPath('user.role', 'resident')
            ->assertJsonPath('user.email', 'ana.reyes@example.com') // stored lowercase
            ->assertJsonPath('user.phone', '09171234567'); // spaces removed

        $user = User::where('email', 'ana.reyes@example.com')->firstOrFail();
        $profile = $user->residentProfile()->with('barangay')->firstOrFail();
        $this->assertSame('Buhangin Proper', $profile->barangay->name);
        $this->assertSame('12 Rizal St', $profile->address);
        $this->assertSame('Davao City', $profile->city);
        $this->assertSame('Davao del Sur', $profile->province);

        // The returned token works straight away.
        $this->withToken($response->json('token'))->getJson('/api/me')->assertOk();
    }

    public function test_profile_photo_is_stored(): void
    {
        $response = $this->post('/api/register', $this->validData([
            'profile_photo' => UploadedFile::fake()->image('me.jpg', 200, 200),
        ]), ['Accept' => 'application/json']);

        $response->assertCreated();
        $path = User::firstWhere('email', 'ana.reyes@example.com')->profile_photo;
        Storage::disk('public')->assertExists($path);
        $response->assertJsonPath('user.profilePhoto', '/storage/'.$path);
    }

    public function test_photo_over_5mb_is_rejected(): void
    {
        $this->post('/api/register', $this->validData([
            'profile_photo' => UploadedFile::fake()->image('big.jpg')->size(6000),
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('profile_photo');
    }

    public function test_email_must_be_unique_ignoring_case(): void
    {
        $this->postJson('/api/register', $this->validData())->assertCreated();

        $this->postJson('/api/register', $this->validData(['email' => 'ANA.REYES@example.com']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email' => 'already registered']);
    }

    public function test_invalid_input_returns_field_errors(): void
    {
        $this->postJson('/api/register', $this->validData([
            'phone' => '12345',
            'password_confirmation' => 'different',
            'barangay' => 'Atlantis',
            'postal_code' => 'ABCD',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone', 'password', 'barangay', 'postal_code']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_client_cannot_choose_a_role(): void
    {
        $this->postJson('/api/register', $this->validData(['role' => 'admin']))->assertCreated();

        $this->assertSame('resident', User::firstWhere('email', 'ana.reyes@example.com')->role);
    }

    public function test_login_ignores_email_case(): void
    {
        $this->postJson('/api/register', $this->validData())->assertCreated();

        $this->postJson('/api/login', ['email' => 'ANA.reyes@EXAMPLE.com', 'password' => 'secret123'])->assertOk();
    }
}
