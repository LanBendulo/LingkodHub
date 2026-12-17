<?php

namespace App\Notifications;

use App\Models\BookingDispute;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

/** Tells admins a resident reported a problem with a job, so someone can resolve it. */
class DisputeNotification extends AppNotification
{
    public function __construct(public BookingDispute $dispute)
    {
        $this->dispute->loadMissing(['booking.providerService.service', 'booking.providerService.provider', 'booking.resident.user']);
    }

    public static function toAdmins(BookingDispute $dispute): void
    {
        $admins = User::query()->where('role', 'admin')->where('status', 'active')->get();
        Notification::send($admins, new self($dispute));
    }

    protected function payload(User $notifiable): array
    {
        $booking = $this->dispute->booking;

        return [
            'kind' => 'dispute.opened',
            'title' => 'Problem reported',
            'message' => sprintf('%s reported a problem with %s by %s (%s): %s.',
                self::shortName($booking->resident->user), $booking->providerService->service->name,
                $booking->providerService->provider->business_name, $booking->reference(), $this->dispute->reasonLabel()),
            'link' => '/admin/disputes',
            'icon' => 'bi-flag',
            'tone' => 'warning',
            'bookingId' => $booking->id,
        ];
    }
}
