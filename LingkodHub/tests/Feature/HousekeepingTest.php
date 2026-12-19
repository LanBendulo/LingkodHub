<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/** Logins expire after 30 days and are cleaned up; the demo provider comes with sample, checked documents. */
class HousekeepingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    public function test_a_login_lasts_30_days(): void
    {
        $token = $this->postJson('/api/login', ['email' => 'resident@demo.com', 'password' => 'demo123'])->assertOk()->json('token');

        $this->travel(29)->days();
        $this->withToken($token)->getJson('/api/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->travel(2)->days();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_expired_logins_are_deleted_by_the_daily_cleanup(): void
    {
        $user = User::firstWhere('email', 'provider@demo.com');
        $old = $user->createToken('old')->accessToken;
        $old->forceFill(['created_at' => now()->subDays(32)])->save();
        $recent = $user->createToken('recent')->accessToken;

        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertSuccessful();

        $this->assertNull(PersonalAccessToken::find($old->id));
        $this->assertNotNull(PersonalAccessToken::find($recent->id));
        $this->assertTrue(collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->contains(fn ($event) => str_contains($event->command ?? '', 'sanctum:prune-expired')));
    }

    public function test_the_demo_provider_has_sample_documents_checked_by_an_admin(): void
    {
        $provider = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
        $id = $provider->governmentIds()->sole();
        $selfie = $provider->faceVerifications()->sole();

        $this->assertSame(['approved', 'passed'], [$id->review_status, $selfie->verification_result]);
        foreach ([$id->front_image, $id->back_image, $selfie->selfie_image] as $path) {
            Storage::disk('local')->assertExists($path);
        }

        $this->withToken(User::firstWhere('email', 'resident@demo.com')->createToken('t')->plainTextToken)
            ->getJson("/api/providers/{$provider->id}")->assertOk()
            ->assertJsonPath('data.verifications.identityVerified', true)
            ->assertJsonPath('data.verifications.faceVerified', true);

        // Running the seeder again adds nothing twice.
        $this->seed(DatabaseSeeder::class);
        $this->assertSame([1, 1], [$provider->governmentIds()->count(), $provider->faceVerifications()->count()]);
    }
}
