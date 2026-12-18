<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** The "reset your password" email. Its link opens the website's /reset-password page. */
class ResetPasswordNotification extends ResetPassword
{
    public static function linkFor(string $token, string $email): string
    {
        return rtrim(config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $email,
        ]);
    }

    public function toMail($notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Reset your LingkodHub password')
            ->greeting("Hi {$notifiable->first_name},")
            ->line('We received a request to reset the password for your LingkodHub account.')
            ->action('Choose a new password', self::linkFor($this->token, $notifiable->getEmailForPasswordReset()))
            ->line("This link works once and expires in {$minutes} minutes.")
            ->line('If you did not ask for this, you can ignore this email. Your password stays the same.')
            ->salutation('LingkodHub');
    }
}
