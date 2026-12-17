<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * New chat message. Only one unread message notification is kept per booking:
 * a newer message replaces it, so a busy conversation doesn't flood the bell.
 */
class MessageNotification extends AppNotification
{
    public const KIND = 'message.received';

    public function __construct(public Message $message, public string $senderName, public string $recipientRole)
    {
    }

    /** Notifies the other participant about $message (replacing their older unread one for this booking). */
    public static function send(Booking $booking, Message $message, User $sender, User $recipient): void
    {
        $recipientRole = $booking->participantRole($recipient);
        $senderName = match (true) {
            // Residents know the provider by their business name.
            $recipientRole === 'resident' => $booking->providerService->provider->business_name,
            $booking->contactVisible() => trim("{$sender->first_name} {$sender->last_name}"),
            default => self::shortName($sender),
        };

        self::unreadFor($recipient, $booking->id)->each->delete();
        $recipient->notify(new self($message, $senderName, $recipientRole));
    }

    /** Marks $user's unread message notifications for this booking as read (they opened the chat). */
    public static function markReadFor(User $user, int $bookingId): void
    {
        self::unreadFor($user, $bookingId)->each->markAsRead();
    }

    /** The user's unread message notifications for one booking (filtered in PHP: JSON number comparisons differ between databases). */
    private static function unreadFor(User $user, int $bookingId)
    {
        return $user->unreadNotifications()
            ->where('type', self::class)
            ->get()
            ->filter(fn ($notification) => (int) ($notification->data['bookingId'] ?? 0) === $bookingId);
    }

    protected function payload(User $notifiable): array
    {
        $bookingId = $this->message->booking_id;

        return [
            'kind' => self::KIND,
            'title' => "New message from {$this->senderName}",
            'message' => Str::limit($this->message->body, 120),
            'link' => $this->recipientRole === 'provider'
                ? "/provider/booking/{$bookingId}?chat=1"
                : "/resident/bookings/{$bookingId}?chat=1",
            'icon' => 'bi-chat-dots',
            'tone' => 'primary',
            'bookingId' => $bookingId,
        ];
    }
}
