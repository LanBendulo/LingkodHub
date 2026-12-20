<?php

namespace App\Notifications;

use App\Mail\BrandedMail;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * "Welcome, please confirm your email": sent when someone signs up and after they change their email.
 * The link opens the website's /verify-email page, which passes the signed values on to the API
 * (POST /api/email/verify/{id}/{hash}?expires=...&signature=..., see EmailVerificationController).
 */
class VerifyEmailNotification extends Notification
{
    /** How long the link works. */
    public const HOURS = 24;

    /** Why the link is sent: it changes the wording. */
    public const SIGNUP = 'signup';

    public const CHANGED = 'changed';

    public const RESEND = 'resend';

    public function __construct(public string $reason = self::RESEND) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public static function linkFor(object $notifiable): string
    {
        // Relative signature: the website and the API run on different addresses, so only the path and query are signed.
        $signed = URL::temporarySignedRoute('verification.verify', now()->addHours(self::HOURS), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ], absolute: false);
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return BrandedMail::link('/verify-email?'.http_build_query([
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
            'expires' => $query['expires'],
            'signature' => $query['signature'],
        ]));
    }

    public function toMail(object $notifiable): BrandedMail
    {
        [$heading, $intro] = match ($this->reason) {
            self::SIGNUP => ['Welcome to LingkodHub!',
                'Thanks for signing up. Please confirm that this is your email address, so we can reach you about your bookings.'],
            self::CHANGED => ['Confirm your new email',
                'You changed the email of your LingkodHub account to this address. Please confirm it.'],
            default => ['Confirm your email', 'Here is a new link to confirm the email address of your LingkodHub account.'],
        };

        return (new BrandedMail(
            subjectLine: 'Confirm your email for LingkodHub',
            heading: $heading,
            greeting: "Hi {$notifiable->first_name},",
            lines: [
                $intro,
                'Until you do, you can look around, but you can\'t book services, send messages or have a business approved.',
            ],
            action: ['label' => 'Confirm my email', 'url' => self::linkFor($notifiable)],
            notes: [
                'This link works for '.self::HOURS.' hours. After that, sign in and press "Resend link".',
                'If you didn\'t make a LingkodHub account, you can ignore this email.',
            ],
        ))->to($notifiable->email, trim("{$notifiable->first_name} {$notifiable->last_name}"));
    }
}
