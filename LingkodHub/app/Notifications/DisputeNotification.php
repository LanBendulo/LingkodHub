<?php

namespace App\Notifications;

use App\Models\BookingDispute;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

/** Tells admins a resident reported a problem with a job (or the provider answered one), so someone can resolve it. */
class DisputeNotification extends AppNotification
{
    public const OPENED = 'opened';

    public const ANSWERED = 'answered';

    public function __construct(public BookingDispute $dispute, public string $event = self::OPENED)
    {
        $this->dispute->loadMissing(['booking.providerService.service', 'booking.providerService.provider', 'booking.resident.user']);
    }

    protected function emailed(): bool
    {
        return true;
    }

    public static function toAdmins(BookingDispute $dispute, string $event = self::OPENED): void
    {
        $admins = User::query()->where('role', 'admin')->where('status', 'active')->get();
        Notification::send($admins, new self($dispute, $event));
    }

    protected function payload(User $notifiable): array
    {
        $booking = $this->dispute->booking;
        $service = $booking->providerService->service->name;
        $business = $booking->providerService->provider->business_name;

        return $this->event === self::ANSWERED
            ? [
                'kind' => 'dispute.answered',
                'title' => 'Provider answered a report',
                'message' => sprintf('%s answered the problem reported on %s (%s). Both sides are in.', $business, $service, $booking->reference()),
                'link' => '/admin/disputes',
                'icon' => 'bi-chat-left-text',
                'tone' => 'info',
                'bookingId' => $booking->id,
            ]
            : [
                'kind' => 'dispute.opened',
                'title' => $this->dispute->after_completion ? 'Problem reported after a job' : 'Problem reported',
                'message' => sprintf('%s reported a problem with %s by %s (%s)%s: %s.',
                    self::shortName($booking->resident->user), $service, $business, $booking->reference(),
                    $this->dispute->after_completion ? ', after it was completed' : '', $this->dispute->reasonLabel()),
                'link' => '/admin/disputes',
                'icon' => 'bi-flag',
                'tone' => 'warning',
                'bookingId' => $booking->id,
            ];
    }
}
