<?php

namespace Tests\Feature;

use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProviderReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // includes an approved demo provider
        Storage::fake('public');
        // The private disk is real (a fake one cannot make signed links); files are removed in tearDown.
    }

    protected function tearDown(): void
    {
        $paths = \App\Models\GovernmentId::query()->get(['front_image', 'back_image'])
            ->flatMap(fn ($id) => [$id->front_image, $id->back_image])
            ->merge(\App\Models\FaceVerification::query()->pluck('selfie_image'))
            ->filter()->all();
        Storage::disk('local')->delete($paths);

        parent::tearDown();
    }

    /** Registers a provider through the real endpoint; returns their (pending) profile, with the email confirmed unless $confirmed is false. */
    private function pendingProvider(string $email = 'pedro@example.com', string $business = 'Garcia Plumbing', bool $confirmed = true): ProviderProfile
    {
        $this->post('/api/register/provider', [
            'first_name' => 'Pedro', 'last_name' => 'Garcia', 'email' => $email,
            'phone' => '09175550000', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'business_name' => $business, 'business_description' => 'Plumbing.', 'business_phone' => '09175550001',
            'experience_years' => 5, 'house_no' => '7', 'street' => 'Mabini St',
            'barangay' => 'Buhangin Proper', 'postal_code' => '8000',
            'services' => [['service_id' => Service::firstWhere('name', 'Leak Repair')->id, 'price' => 250]],
            'id_type' => 'national-id',
            'id_front' => UploadedFile::fake()->image('front.jpg'),
            'id_back' => UploadedFile::fake()->image('back.jpg'),
            'selfie' => UploadedFile::fake()->image('selfie.jpg'),
            'introduction' => 'Hi.', 'terms_accepted' => '1', 'id_check_consent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $provider = ProviderProfile::whereHas('user', fn ($q) => $q->where('email', $email))->firstOrFail();
        if ($confirmed) {
            $provider->user->markEmailAsVerified();
        }

        return $provider;
    }

    public function test_a_provider_must_confirm_their_email_before_approval(): void
    {
        $provider = $this->pendingProvider(confirmed: false);

        $this->admin()->getJson("/api/admin/providers/{$provider->id}")->assertOk()
            ->assertJsonPath('data.owner.emailVerified', false);
        $this->admin()->postJson("/api/admin/providers/{$provider->id}/approve")
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, "hasn't confirmed their email"));
        $this->assertSame('pending', $provider->refresh()->verification_status);

        $provider->user->markEmailAsVerified();
        $this->admin()->postJson("/api/admin/providers/{$provider->id}/approve")->assertOk();
    }

    private function actingAsRole(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function admin(): static
    {
        return $this->actingAsRole('admin@demo.com');
    }

    public function test_only_admins_can_review_providers(): void
    {
        $provider = $this->pendingProvider();

        $this->getJson('/api/admin/providers')->assertUnauthorized();
        foreach (['resident@demo.com', 'provider@demo.com'] as $email) {
            $this->actingAsRole($email)->getJson('/api/admin/providers')->assertForbidden();
            $this->actingAsRole($email)->postJson("/api/admin/providers/{$provider->id}/approve")->assertForbidden();
        }
        $this->assertSame('pending', $provider->fresh()->verification_status);
    }

    public function test_list_shows_pending_first_with_counts_and_filters(): void
    {
        $this->pendingProvider();

        $response = $this->admin()->getJson('/api/admin/providers')->assertOk();
        $this->assertSame(['Garcia Plumbing', 'Santos Home Services'], $response->json('data.*.businessName'));
        $response->assertJsonPath('meta.counts', ['all' => 2, 'pending' => 1, 'approved' => 1, 'rejected' => 0])
            ->assertJsonPath('data.0.owner.email', 'pedro@example.com')
            ->assertJsonPath('data.0.services.0.name', 'Leak Repair')
            ->assertJsonMissingPath('data.0.governmentIds'); // documents only in the detail view

        $this->admin()->getJson('/api/admin/providers?status=approved')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.businessName', 'Santos Home Services');

        $this->admin()->getJson('/api/admin/providers?search=PEDRO')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.businessName', 'Garcia Plumbing');
        $this->admin()->getJson('/api/admin/providers?search=santos home')
            ->assertJsonCount(1, 'data');

        $this->admin()->getJson('/api/admin/providers?status=banned')->assertStatus(422);
    }

    public function test_detail_has_working_short_lived_links_to_private_documents(): void
    {
        $provider = $this->pendingProvider();

        $detail = $this->admin()->getJson("/api/admin/providers/{$provider->id}")->assertOk();
        $detail->assertJsonPath('data.governmentIds.0.type', 'national-id')
            ->assertJsonPath('data.selfies.0.result', 'pending')
            ->assertJsonPath('data.serviceAreas', ['Buhangin Proper']);

        $front = $detail->json('data.governmentIds.0.frontUrl');
        $this->assertStringStartsWith('/storage/provider-ids/', $front);
        $this->assertStringContainsString('signature=', $front);

        $this->get($front)->assertOk();                                  // signed link works
        $this->get(strtok($front, '?'))->assertForbidden();               // without signature: refused
        $this->travel(11)->minutes();
        $this->get($front)->assertForbidden();                            // expired after 10 minutes
    }

    public function test_admin_can_approve_a_pending_provider(): void
    {
        $provider = $this->pendingProvider();

        $this->admin()->postJson("/api/admin/providers/{$provider->id}/approve", ['remarks' => 'Documents look good.'])
            ->assertOk()
            ->assertJsonPath('message', 'Provider approved.')
            ->assertJsonPath('data.verificationStatus', 'approved')
            ->assertJsonPath('data.application.reviewedBy', 'Admin User');

        $provider->refresh();
        $this->assertTrue($provider->is_verified);
        $this->assertSame('approved', $provider->governmentIds()->value('review_status'));
        $this->assertSame('passed', $provider->faceVerifications()->value('verification_result'));
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => User::firstWhere('email', 'admin@demo.com')->id,
            'action' => 'provider.approved',
        ]);

        // The provider now sees they are approved.
        $this->actingAsRole('pedro@example.com')->getJson('/api/provider/profile')
            ->assertJsonPath('data.verificationStatus', 'approved')
            ->assertJsonPath('data.application.remarks', 'Documents look good.');

        // Admins were told about the application; the provider about the decision.
        $this->admin()->getJson('/api/notifications')
            ->assertJsonPath('meta.unreadCount', 1)
            ->assertJsonPath('data.0.kind', 'provider.submitted')
            ->assertJsonPath('data.0.message', 'Garcia Plumbing (Pedro Garcia) applied to offer services and is waiting for review.')
            ->assertJsonPath('data.0.link', '/admin/providers');
        $this->actingAsRole('pedro@example.com')->getJson('/api/notifications')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Your application was approved')
            ->assertJsonPath('data.0.link', '/provider/dashboard');
    }

    public function test_rejecting_needs_a_reason_that_the_provider_can_see(): void
    {
        $provider = $this->pendingProvider();

        $this->admin()->postJson("/api/admin/providers/{$provider->id}/reject")
            ->assertStatus(422)->assertJsonValidationErrors('remarks');
        $this->assertSame('pending', $provider->fresh()->verification_status);

        $this->admin()->postJson("/api/admin/providers/{$provider->id}/reject", ['remarks' => 'ID photo is blurry.'])
            ->assertOk()->assertJsonPath('data.verificationStatus', 'rejected');

        $this->assertFalse($provider->fresh()->is_verified);
        $this->assertSame('failed', $provider->faceVerifications()->value('verification_result'));
        $this->actingAsRole('pedro@example.com')->getJson('/api/provider/profile')
            ->assertJsonPath('data.verificationStatus', 'rejected')
            ->assertJsonPath('data.application.remarks', 'ID photo is blurry.');
        $this->actingAsRole('pedro@example.com')->getJson('/api/notifications')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Your application was not approved')
            ->assertJsonPath('data.0.message', 'Garcia Plumbing was not approved. Reason: ID photo is blurry.');
    }

    public function test_an_application_can_only_be_decided_once(): void
    {
        $provider = $this->pendingProvider();
        $this->admin()->postJson("/api/admin/providers/{$provider->id}/approve")->assertOk();

        $this->admin()->postJson("/api/admin/providers/{$provider->id}/reject", ['remarks' => 'Changed my mind'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This application is no longer pending (it is approved).');
        $this->assertSame('approved', $provider->fresh()->verification_status);
        $this->assertSame(1, $provider->user->notifications()->count()); // no second decision notice
    }

    public function test_unknown_provider_returns_404(): void
    {
        $this->admin()->getJson('/api/admin/providers/999999')->assertNotFound();
    }
}
