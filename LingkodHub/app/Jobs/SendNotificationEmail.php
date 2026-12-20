<?php

namespace App\Jobs;

use App\Mail\BrandedMail;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Sends one notification email (see App\Notifications\Channels\QueuedMailChannel). The scheduler runs the queue every
 * minute (routes/console.php), so these go out within about a minute.
 */
class SendNotificationEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Seconds to wait before trying again when the mail server fails. */
    public array $backoff = [60, 300];

    /** @param  array{title: string, message: string, link: ?string}  $payload */
    public function __construct(public int $userId, public array $payload) {}

    public function handle(): void
    {
        $user = User::find($this->userId);
        // Checked again here: the switch may have been turned off since.
        if (! $user || ! $user->wantsNotificationEmails()) {
            return;
        }

        $link = $this->payload['link'] ?? null;
        Mail::to($user->email, trim("{$user->first_name} {$user->last_name}"))->send(new BrandedMail(
            subjectLine: $this->payload['title'],
            heading: $this->payload['title'],
            greeting: "Hi {$user->first_name},",
            lines: [$this->payload['message']],
            action: $link ? ['label' => 'Open in LingkodHub', 'url' => BrandedMail::link($link)] : null,
            settingsUrl: BrandedMail::link(self::settingsPage($user)),
        ));
    }

    /** Where each kind of account turns notification emails off. */
    public static function settingsPage(User $user): string
    {
        return match ($user->role) {
            'admin' => '/admin/settings?section=email',
            'provider' => '/provider/profile#email-settings',
            default => '/resident/profile#email-settings',
        };
    }
}
