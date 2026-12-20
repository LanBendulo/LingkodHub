<?php

namespace App\Notifications;

use App\Mail\BrandedMail;
use Illuminate\Auth\Notifications\ResetPassword;

/** The "reset your password" email. Its link opens the website's /reset-password page. */
class ResetPasswordNotification extends ResetPassword
{
    public static function linkFor(string $token, string $email): string
    {
        return BrandedMail::link('/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $email,
        ]));
    }

    public function toMail($notifiable): BrandedMail
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new BrandedMail(
            subjectLine: 'Reset your LingkodHub password',
            heading: 'Reset your password',
            greeting: "Hi {$notifiable->first_name},",
            lines: ['We received a request to reset the password for your LingkodHub account.'],
            action: ['label' => 'Choose a new password', 'url' => self::linkFor($this->token, $notifiable->getEmailForPasswordReset())],
            notes: [
                "This link works once and expires in {$minutes} minutes.",
                'If you did not ask for this, you can ignore this email. Your password stays the same.',
            ],
        ))->to($notifiable->getEmailForPasswordReset(), trim("{$notifiable->first_name} {$notifiable->last_name}"));
    }
}
