<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationEmail;
use App\Mail\BrandedMail;
use App\Models\Booking;
use App\Models\ProviderService;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Email verification, the branded emails and notification emails. */
class EmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Maria Santos, admin (all confirmed)
        User::query()->update(['email_notifications' => true]); // the demo accounts have them off (made-up addresses)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        config(['app.frontend_url' => 'https://lingkodhub.test']);
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function register(string $email = 'ana@example.com'): User
    {
        $this->postJson('/api/register', [
            'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $email, 'phone' => '09171234567',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'house_no' => '12', 'street' => 'Rizal St', 'barangay' => 'Buhangin Proper', 'postal_code' => '8000',
        ])->assertCreated()->assertJsonPath('user.emailVerified', false)->assertJsonPath('user.emailNotifications', true);

        return User::firstWhere('email', $email);
    }

    /** The /verify-email link from the email, split into the values the website posts to the API. */
    private function linkValues(User $user): array
    {
        $link = VerifyEmailNotification::linkFor($user);
        $this->assertStringStartsWith('https://lingkodhub.test/verify-email?', $link);
        parse_str(parse_url($link, PHP_URL_QUERY), $values);

        return $values;
    }

    private function verify(array $v)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => ''])
            ->postJson("/api/email/verify/{$v['id']}/{$v['hash']}?expires={$v['expires']}&signature={$v['signature']}");
    }

    private function book(string $email = 'resident@demo.com')
    {
        $service = ProviderService::query()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))
            ->whereHas('provider', fn ($q) => $q->where('business_name', 'Santos Home Services'))
            ->firstOrFail();

        return $this->as($email)->postJson('/api/bookings', [
            'provider_service_id' => $service->id, 'booking_date' => '2026-12-14', 'booking_time' => '10:00', 'notes' => 'Windows.',
            'address' => '12 Rizal St', 'barangay' => 'Buhangin Proper', 'payment_method' => 'cash',
        ]);
    }

    public function test_signing_up_sends_a_link_and_blocks_booking_until_it_is_opened(): void
    {
        Notification::fake();
        $user = $this->register();

        Notification::assertSentTo($user, VerifyEmailNotification::class, function ($n) use ($user) {
            $mail = $n->toMail($user);
            $this->assertSame('Confirm your email for LingkodHub', $mail->subjectLine);
            $this->assertSame('Welcome to LingkodHub!', $mail->heading);
            $this->assertStringContainsString('Confirm my email', $mail->render());

            return true;
        });

        // Looking around works; booking, applying as a provider and chatting wait for the confirmation.
        $this->as('ana@example.com')->getJson('/api/resident/profile')->assertOk();
        $this->book('ana@example.com')->assertForbidden()->assertJsonPath('code', 'email-unverified');
        $this->as('ana@example.com')->postJson('/api/account/provider-side', [])->assertForbidden()
            ->assertJsonPath('code', 'email-unverified');
        $someBooking = $this->book()->json('data.id');
        $this->as('ana@example.com')->postJson("/api/bookings/{$someBooking}/messages", ['body' => 'Hi'])->assertForbidden()
            ->assertJsonPath('code', 'email-unverified');

        // Opening the link works without signing in.
        $this->verify($this->linkValues($user))->assertOk()->assertJsonPath('message', 'Email confirmed. Thank you!');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->as('ana@example.com')->getJson('/api/me')->assertJsonPath('data.emailVerified', true);
        $this->book('ana@example.com')->assertCreated();

        // Opening it again is fine.
        $this->verify($this->linkValues($user))->assertOk()->assertJsonPath('message', 'Your email was already confirmed.');
    }

    public function test_a_changed_expired_or_old_link_is_refused(): void
    {
        Notification::fake();
        $user = $this->register();
        $values = $this->linkValues($user);

        $this->verify(['signature' => str_repeat('a', 64)] + $values)->assertForbidden()->assertJsonPath('code', 'invalid-link');
        $this->verify(['id' => User::firstWhere('email', 'resident@demo.com')->id] + $values)->assertForbidden();

        $this->travel(VerifyEmailNotification::HOURS + 1)->hours();
        $this->verify($values)->assertForbidden();
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_changing_the_email_needs_a_new_confirmation(): void
    {
        Notification::fake();
        $user = User::firstWhere('email', 'resident@demo.com');
        $oldLink = $this->linkValues($user);

        $this->as('resident@demo.com')->putJson('/api/account/email', ['email' => 'juan.new@example.com', 'current_password' => 'demo123'])
            ->assertOk()
            ->assertJsonPath('user.emailVerified', false)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'We sent a link there'));

        $user->refresh();
        Notification::assertSentTo($user, VerifyEmailNotification::class, fn ($n) => $n->toMail($user)->heading === 'Confirm your new email');
        $this->verify($oldLink)->assertForbidden(); // made for the old address
        $this->verify($this->linkValues($user))->assertOk();
    }

    public function test_the_link_can_be_sent_again(): void
    {
        Notification::fake();
        $this->register();

        $this->as('ana@example.com')->postJson('/api/email/verification-notification')->assertOk()
            ->assertJsonPath('message', 'We sent a new link to ana@example.com. It works for 24 hours.');
        $ana = User::firstWhere('email', 'ana@example.com');
        Notification::assertSentToTimes($ana, VerifyEmailNotification::class, 2);
        Notification::assertSentTo($ana, VerifyEmailNotification::class, fn ($n) => $n->toMail($ana)->heading === 'Confirm your email');

        $this->as('resident@demo.com')->postJson('/api/email/verification-notification')->assertOk()
            ->assertJsonPath('message', 'Your email is already confirmed.');
    }

    public function test_signing_up_still_works_when_the_mail_server_is_down(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);

        $user = $this->register();
        $this->assertFalse($user->hasVerifiedEmail());
        $this->as('ana@example.com')->postJson('/api/email/verification-notification')->assertStatus(503);
    }

    public function test_important_notifications_are_emailed_in_the_background(): void
    {
        Mail::fake();
        $this->book()->assertCreated();

        // The provider gets "New booking request" by email, with a button to the request in LingkodHub.
        Mail::assertSent(BrandedMail::class, function (BrandedMail $mail) {
            $this->assertTrue($mail->hasTo('provider@demo.com'));
            $this->assertSame('Hi Maria,', $mail->greeting);
            $this->assertSame('Open in LingkodHub', $mail->action['label']);
            $this->assertStringStartsWith('https://lingkodhub.test/provider/', $mail->action['url']);
            $this->assertSame('https://lingkodhub.test/provider/profile#email-settings', $mail->settingsUrl);
            $html = $mail->render();
            $this->assertStringContainsString('Turn them off', $html);
            $this->assertStringContainsString($mail->heading, $html);

            return true;
        });
        Mail::assertSentCount(1);
    }

    public function test_only_plain_data_is_queued(): void
    {
        Queue::fake();
        $this->book()->assertCreated();

        Queue::assertPushed(SendNotificationEmail::class, function (SendNotificationEmail $job) {
            return $job->userId === User::firstWhere('email', 'provider@demo.com')->id
                && is_string($job->payload['title']) && is_string($job->payload['message']);
        });
    }

    public function test_chat_messages_are_not_emailed(): void
    {
        $id = $this->book()->json('data.id');
        Mail::fake();

        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/messages", ['body' => 'Hello!'])->assertCreated();

        Mail::assertNothingSent();
    }

    public function test_the_switch_turns_notification_emails_off(): void
    {
        Mail::fake();
        $this->as('provider@demo.com')->putJson('/api/account/email-notifications', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('user.emailNotifications', false)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'off'));

        $this->book()->assertCreated();
        Mail::assertNothingSent();
        $this->assertSame(1, User::firstWhere('email', 'provider@demo.com')->notifications()->count()); // still in the app

        $this->as('provider@demo.com')->putJson('/api/account/email-notifications', ['enabled' => 'nope'])
            ->assertJsonValidationErrors('enabled');
    }

    public function test_unconfirmed_addresses_get_no_notification_emails(): void
    {
        Mail::fake();
        User::firstWhere('email', 'provider@demo.com')->forceFill(['email_verified_at' => null])->save();

        $this->book()->assertCreated();

        Mail::assertNothingSent();
    }

    public function test_the_password_reset_email_has_the_new_look(): void
    {
        Mail::fake();
        Notification::fake();
        $this->postJson('/api/forgot-password', ['email' => 'resident@demo.com'])->assertOk();

        Notification::assertSentTo(User::firstWhere('email', 'resident@demo.com'), \App\Notifications\ResetPasswordNotification::class,
            function ($n, $channels, $user) {
                $html = $n->toMail($user)->render();
                $this->assertStringContainsString('Reset your password', $html);
                $this->assertStringNotContainsString('Turn them off', $html); // account emails can't be turned off

                return true;
            });
    }

    public function test_the_confirm_command(): void
    {
        Notification::fake();
        $user = $this->register();

        $this->artisan('email:confirm', ['email' => 'ANA@example.com'])->expectsOutputToContain('Confirmed ana@example.com')->assertSuccessful();
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->artisan('email:confirm', ['email' => 'nobody@example.com'])->assertFailed();
    }

    public function test_the_test_email_command(): void
    {
        Mail::fake();

        $this->artisan('mail:test', ['email' => 'me@example.com'])->assertSuccessful();

        Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail) => $mail->hasTo('me@example.com')
            && $mail->subjectLine === 'Test email from LingkodHub');
    }
}
