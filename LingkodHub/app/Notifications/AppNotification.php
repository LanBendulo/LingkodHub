<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\Channels\OrderedDatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * In-app notification saved to the notifications table (sent straight away, not queued).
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
        return [OrderedDatabaseChannel::class];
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
