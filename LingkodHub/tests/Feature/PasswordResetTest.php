<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['email' => 'maria@example.com', 'password' => 'old-password']);
    }

    public function test_forgot_password_emails_a_link_to_the_website(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://lingkodhub.test/']);
        $user = $this->user();

        $this->postJson('/api/forgot-password', ['email' => '  Maria@Example.com '])
            ->assertOk()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'If an account uses this email'));

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use ($user) {
            $mail = $n->toMail($user);
            $this->assertSame(
                'https://lingkodhub.test/reset-password?token='.$n->token.'&email=maria%40example.com',
                $mail->action['url'],
            );
            $this->assertSame('Reset your LingkodHub password', $mail->subjectLine);
            $this->assertStringContainsString('Choose a new password', $mail->render()); // the branded email

            return true;
        });
    }

    public function test_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        $this->user();

        $known = $this->postJson('/api/forgot-password', ['email' => 'maria@example.com'])->json('message');
        $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertJsonPath('message', $known);

        Notification::assertSentTimes(ResetPasswordNotification::class, 1);
    }

    public function test_archived_account_gets_no_email(): void
    {
        Notification::fake();
        $user = $this->user();
        $user->delete();

        $this->postJson('/api/forgot-password', ['email' => 'maria@example.com'])->assertOk();

        Notification::assertNothingSent();
    }

    public function test_email_is_required_and_must_look_like_one(): void
    {
        $this->postJson('/api/forgot-password', ['email' => 'not-an-email'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_reset_changes_the_password_and_signs_out_everywhere(): void
    {
        $user = $this->user();
        $user->createToken('phone');
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'MARIA@example.com',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertOk()->assertJsonPath('message', 'Your password has been changed. You can now log in with it.');

        $user->refresh();
        $this->assertTrue(Hash::check('brand-new-pass', $user->password));
        $this->assertSame(0, $user->tokens()->count());

        $this->postJson('/api/login', ['email' => 'maria@example.com', 'password' => 'brand-new-pass'])->assertOk();
        $this->postJson('/api/login', ['email' => 'maria@example.com', 'password' => 'old-password'])->assertStatus(422);
    }

    public function test_a_link_works_only_once(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);
        $body = ['token' => $token, 'email' => 'maria@example.com', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'];

        $this->postJson('/api/reset-password', $body)->assertOk();
        $this->postJson('/api/reset-password', $body)
            ->assertStatus(422)
            ->assertJsonPath('errors.token.0', 'This reset link is invalid or has expired. Please ask for a new one.');
    }

    public function test_wrong_token_is_refused_and_password_stays(): void
    {
        $user = $this->user();
        Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'token' => 'made-up',
            'email' => 'maria@example.com',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertStatus(422)->assertJsonValidationErrors('token');

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_expired_link_is_refused(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);
        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

        $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'maria@example.com',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertStatus(422)->assertJsonValidationErrors('token');
    }

    public function test_new_password_must_be_confirmed_and_long_enough(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'token' => $token, 'email' => 'maria@example.com',
            'password' => 'brand-new-pass', 'password_confirmation' => 'different-pass',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->postJson('/api/reset-password', [
            'token' => $token, 'email' => 'maria@example.com',
            'password' => 'short', 'password_confirmation' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }
}
