<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\Channels\OrderedDatabaseChannel;
use App\Notifications\Channels\QueuedMailChannel;
use Illuminate\Notifications\Notification;

/**
 * In-app notification saved to the notifications table (sent straight away, not queued).
 * The important ones (emailed() returns true) are also emailed in the background, to users who confirmed their
 * email and left the email switch on (User::wantsNotificationEmails()).
 * Rows get time-ordered ids, so the newest can be listed first even within the same second.
 *
 * Every notification stores the same shape so the pages can show any kind:
 * kind, title, message, link (a page in the app), icon (Bootstrap icon) and tone.
 */
abstract class AppNotification extends Notification
{
    /** @return array{kind: string, title: string, message: string, link: ?string, icon: string, tone: string} */
    abstract protected function payload(User $notifiable): array;

    public function via(object $notifiable): array
    {
        $channels = [OrderedDatabaseChannel::class];
        if ($notifiable instanceof User && $this->emailed() && $notifiable->wantsNotificationEmails()) {
            $channels[] = QueuedMailChannel::class;
        }

        return $channels;
    }

    /**
     * Whether this notification is also emailed: only things people must act on or must know (a new request,
     * accepted, cancelled, a payment checked...). Chat messages and reviews stay in the app.
     */
    protected function emailed(): bool
    {
        return false;
    }

    public function toArray(object $notifiable): array
    {
        return $this->payload($notifiable);
    }

    /** "Juan D.": first name and last initial, as shown before contact details are shared. */
    protected static function shortName(?User $user): string
    {
        return $user ? trim($user->first_name.' '.mb_substr($user->last_name, 0, 1).'.') : 'A resident';
    }

    /** "Dec 16 at 10:00 AM". */
    protected static function when(Booking $booking): string
    {
        return $booking->booking_date->format('M j').' at '.date('g:i A', strtotime($booking->booking_time));
    }
}
