<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function tokenFor(string $email): string
    {
        return User::firstWhere('email', $email)->createToken('test')->plainTextToken;
    }

    public function test_provider_routes_need_a_login(): void
    {
        $this->getJson('/api/provider/profile')->assertUnauthorized();
    }

    public function test_residents_and_admins_cannot_use_provider_routes(): void
    {
        foreach (['resident@demo.com', 'admin@demo.com'] as $email) {
            $this->withToken($this->tokenFor($email))->getJson('/api/provider/profile')
                ->assertForbidden()
                ->assertJsonPath('message', 'You do not have access to this page.');
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_provider_can_see_their_own_profile(): void
    {
        $this->withToken($this->tokenFor('provider@demo.com'))->getJson('/api/provider/profile')
            ->assertOk()
            ->assertJsonPath('data.businessName', 'Santos Home Services')
            ->assertJsonPath('data.verificationStatus', 'approved')
            ->assertJsonPath('data.application.status', 'approved')
            ->assertJsonCount(3, 'data.services');
    }
}
