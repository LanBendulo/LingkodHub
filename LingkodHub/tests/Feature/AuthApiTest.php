<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_log_in_and_gets_role_from_the_database(): void
    {
        User::factory()->create([
            'email' => 'maria@example.com',
            'password' => 'secret123',
            'role' => 'provider',
            'first_name' => 'Maria',
            'last_name' => 'Santos',
        ]);

        $response = $this->postJson('/api/login', ['email' => 'maria@example.com', 'password' => 'secret123']);

        $response->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']])
            ->assertJsonPath('user.role', 'provider')
            ->assertJsonPath('user.name', 'Maria Santos')
            ->assertJsonMissingPath('user.password');
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['email' => 'maria@example.com', 'password' => 'secret123']);

        $this->postJson('/api/login', ['email' => 'maria@example.com', 'password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_unknown_email_is_rejected_with_the_same_message(): void
    {
        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'secret123'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        User::factory()->create(['email' => 'maria@example.com', 'password' => 'secret123', 'status' => 'suspended']);

        $this->postJson('/api/login', ['email' => 'maria@example.com', 'password' => 'secret123'])
            ->assertForbidden();
    }

    public function test_archived_user_cannot_log_in(): void
    {
        $user = User::factory()->create(['email' => 'maria@example.com', 'password' => 'secret123']);
        $user->delete(); // soft delete = archived

        $this->postJson('/api/login', ['email' => 'maria@example.com', 'password' => 'secret123'])
            ->assertStatus(422);
    }

    public function test_token_gives_access_to_me_until_logout(): void
    {
        User::factory()->create(['email' => 'maria@example.com', 'password' => 'secret123']);
        $token = $this->postJson('/api/login', ['email' => 'maria@example.com', 'password' => 'secret123'])->json('token');

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'maria@example.com');

        $this->withToken($token)->postJson('/api/logout')->assertNoContent();

        // Forget the user resolved during this test so the revoked token is checked again.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_requires_a_token(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }
}
