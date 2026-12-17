<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\User;
use InvalidArgumentException;

/**
 * A booking changed. Providers hear about new requests and resident cancellations;
 * residents hear about everything the provider does.
 */
class BookingNotification extends AppNotification
{
    // To the provider
    public const REQUESTED = 'requested';

    public const CANCELLED_BY_RESIDENT = 'cancelled-by-resident';

    // To the resident
    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const STARTED = 'started';

    public const COMPLETED = 'completed';

    public const CANCELLED_BY_PROVIDER = 'cancelled-by-provider';

    public function __construct(public Booking $booking, public string $event, public ?string $reason = null)
    {
        $this->booking->loadMissing(['providerService.service', 'providerService.provider', 'resident.user']);
    }

    /** Sends the notification for $event to whoever needs it (the provider or the resident). */
    public static function send(Booking $booking, string $event, ?string $reason = null): void
    {
        $notification = new self($booking, $event, $reason);
        $recipient = in_array($event, [self::REQUESTED, self::CANCELLED_BY_RESIDENT], true)
            ? $booking->providerService->provider->user
            : $booking->resident->user;

        $recipient?->notify($notification);
    }

    protected function payload(User $notifiable): array
    {
        $booking = $this->booking;
        $service = $booking->providerService->service->name;
        $business = $booking->providerService->provider->business_name;
        $resident = self::shortName($booking->resident->user);
        $when = self::when($booking);
        $reason = $this->reason ? " Reason: {$this->reason}" : '';
        $providerLink = "/provider/booking/{$booking->id}";
        $residentLink = "/resident/bookings/{$booking->id}";

        [$title, $message, $link, $icon, $tone] = match ($this->event) {
            self::REQUESTED => ['New booking request',
                "{$resident} requested {$service} on {$when}.", $providerLink, 'bi-inbox', 'warning'],
            self::CANCELLED_BY_RESIDENT => ['Booking cancelled',
                "{$resident} cancelled {$service} on {$when}.{$reason}", $providerLink, 'bi-x-circle', 'danger'],
            self::ACCEPTED => ['Booking accepted',
                "{$business} accepted your {$service} booking on {$when}.", $residentLink, 'bi-check-circle', 'success'],
            self::DECLINED => ['Booking declined',
                "{$business} declined your {$service} request.{$reason}", $residentLink, 'bi-x-circle', 'danger'],
            self::STARTED => ['Service started',
                "{$business} has started your {$service}.", $residentLink, 'bi-play-circle', 'primary'],
            self::COMPLETED => ['Service completed',
                "{$business} marked your {$service} as completed. How did it go? Leave a review.", "{$residentLink}?review=1", 'bi-star', 'success'],
            self::CANCELLED_BY_PROVIDER => ['Booking cancelled by provider',
                "{$business} cancelled your {$service} on {$when}.{$reason}", $residentLink, 'bi-x-circle', 'danger'],
            default => throw new InvalidArgumentException("Unknown booking event {$this->event}."),
        };

        return [
            'kind' => "booking.{$this->event}",
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'icon' => $icon,
            'tone' => $tone,
            'bookingId' => $booking->id,
        ];
    }
}
