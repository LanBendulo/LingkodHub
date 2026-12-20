<?php

namespace App\Notifications;

use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Partial refunds (see App\Models\Refund). When one is due, admins are asked to send it, the resident hears it is
 * on its way and the provider hears it comes out of their share; once sent, the resident gets the reference.
 */
class RefundNotification extends AppNotification
{
    public const DUE = 'due';

    public const SENT = 'sent';

    public function __construct(public Refund $refund, public string $event)
    {
        $this->refund->loadMissing(['booking.providerService.service', 'booking.providerService.provider.user', 'booking.resident.user', 'booking.payment']);
    }

    protected function emailed(): bool
    {
        return true;
    }

    /** A new refund is due: tells the admins, the resident and the provider. */
    public static function due(?Refund $refund): void
    {
        if (! $refund) {
            return;
        }
        $notification = new self($refund, self::DUE);
        $booking = $notification->refund->booking;
        $admins = User::query()->where('role', 'admin')->where('status', 'active')->get();

        Notification::send($admins->push($booking->resident->user)->push($booking->providerService->provider->user)->filter(), $notification);
    }

    public static function sent(Refund $refund): void
    {
        $notification = new self($refund, self::SENT);
        $notification->refund->booking->resident->user?->notify($notification);
    }

    protected function payload(User $notifiable): array
    {
        $refund = $this->refund;
        $booking = $refund->booking;
        $service = $booking->providerService->service->name;
        $amount = PaymentNotification::peso($refund->amount);
        $method = $booking->payment?->methodLabel() ?? 'e-wallet';
        $cash = $booking->payment && ! $booking->payment->isEwallet();
        $resident = self::shortName($booking->resident->user);
        $ref = $booking->reference();
        $reason = preg_match('/[.!?]$/u', $refund->reason) ? $refund->reason : "{$refund->reason}.";

        [$title, $message, $link, $icon, $tone] = match (true) {
            $this->event === self::SENT => ['Refund sent',
                "We sent back {$amount} for {$service}.".($refund->refund_reference ? " Reference: {$refund->refund_reference}." : ''),
                "/resident/bookings/{$booking->id}", 'bi-arrow-counterclockwise', 'success'],
            $this->event !== self::DUE => throw new InvalidArgumentException("Unknown refund event {$this->event}."),
            $notifiable->role === 'admin' => ['Refund due',
                "{$ref}: send {$amount} back to {$resident} ({$refund->sourceLabel()}, paid by {$method}).".($cash ? ' The provider kept the cash, so it is charged to their balance.' : ''),
                '/admin/payments?tab=refunds', 'bi-arrow-counterclockwise', 'danger'],
            $booking->participantRole($notifiable) === 'provider' => ['Part of a payment refunded',
                "{$amount} of {$resident}'s payment for {$service} ({$ref}) will be refunded: {$reason}"
                .($cash ? ' You kept the cash, so it is taken from your balance with LingkodHub.' : ' It comes out of your share for this job.'),
                '/provider/earnings', 'bi-arrow-counterclockwise', 'warning'],
            default => ['Refund on its way',
                "LingkodHub will send {$amount} back to you for {$service}: {$reason}",
                "/resident/bookings/{$booking->id}", 'bi-arrow-counterclockwise', 'primary'],
        };

        return [
            'kind' => "refund.{$this->event}",
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'icon' => $icon,
            'tone' => $tone,
            'bookingId' => $booking->id,
            'refundId' => $refund->id,
        ];
    }
}
