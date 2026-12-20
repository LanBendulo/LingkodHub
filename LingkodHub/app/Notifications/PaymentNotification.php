<?php

namespace App\Notifications;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Payment steps. Admins hear about payments to check and refunds to send;
 * residents hear whether their payment went through; providers hear when they've been paid.
 */
class PaymentNotification extends AppNotification
{
    // To admins
    public const SUBMITTED = 'submitted';

    public const REFUND_DUE = 'refund-due';

    // To the resident
    public const VERIFIED = 'verified';

    public const REJECTED = 'rejected';

    public const CASH_CONFIRMED = 'cash-confirmed';

    public const REFUNDED = 'refunded';

    // To the provider
    public const RECEIVED = 'received';

    public function __construct(public Payment $payment, public string $event, public ?string $reason = null)
    {
        $this->payment->loadMissing(['booking.providerService.service', 'booking.providerService.provider.user', 'booking.resident.user']);
    }

    /** Emailed: everything except the provider confirming cash (the resident just handed it over). */
    protected function emailed(): bool
    {
        return $this->event !== self::CASH_CONFIRMED;
    }

    public static function send(Payment $payment, string $event, ?string $reason = null): void
    {
        $notification = new self($payment, $event, $reason);
        $booking = $notification->payment->booking;
        $recipient = $event === self::RECEIVED ? $booking->providerService->provider->user : $booking->resident->user;

        $recipient?->notify($notification);
    }

    public static function toAdmins(Payment $payment, string $event): void
    {
        $admins = User::query()->where('role', 'admin')->where('status', 'active')->get();
        Notification::send($admins, new self($payment, $event));
    }

    public static function peso(float|string $amount): string
    {
        return '₱'.number_format((float) $amount, 2);
    }

    protected function payload(User $notifiable): array
    {
        $payment = $this->payment;
        $booking = $payment->booking;
        $service = $booking->providerService->service->name;
        $resident = self::shortName($booking->resident->user);
        $amount = self::peso($payment->amount).($payment->isExtra() ? ' (extra charge)' : '');
        $method = $payment->methodLabel();
        $ref = $booking->reference();
        $residentLink = "/resident/bookings/{$booking->id}";
        $reason = $this->reason ? " Reason: {$this->reason}" : '';

        [$title, $message, $link, $icon, $tone] = match ($this->event) {
            self::SUBMITTED => ['Payment to verify',
                "{$resident} sent {$amount} by {$method} for {$ref} (reference {$payment->reference_number}).", '/admin/payments', 'bi-wallet2', 'warning'],
            self::REFUND_DUE => ['Refund due',
                "{$ref} was {$booking->status} after {$resident} paid {$amount} by {$method}. Please send a refund.", '/admin/payments?tab=refunds', 'bi-arrow-counterclockwise', 'danger'],
            self::VERIFIED => ['Payment confirmed',
                "We received your {$amount} {$method} payment for {$service}.", "{$residentLink}/receipt", 'bi-receipt', 'success'],
            self::REJECTED => ['Payment not confirmed',
                "We couldn't confirm your {$method} payment for {$service}.{$reason} Please check the reference number and send it again.", $residentLink, 'bi-exclamation-triangle', 'danger'],
            self::CASH_CONFIRMED => ['Cash payment recorded',
                "{$booking->providerService->provider->business_name} confirmed your {$amount} cash payment for {$service}.", "{$residentLink}/receipt", 'bi-receipt', 'success'],
            self::REFUNDED => ['Refund sent',
                "We sent back your {$amount} {$method} payment for {$service}.".($payment->refund_reference ? " Reference: {$payment->refund_reference}." : ''), $residentLink, 'bi-arrow-counterclockwise', 'success'],
            self::RECEIVED => ['Payment received',
                "{$resident}'s {$method} payment for {$service} ({$ref}) was confirmed. ".self::peso($booking->total_amount - $booking->platform_fee).' will be added to your payout.', '/provider/earnings', 'bi-cash-coin', 'success'],
            default => throw new InvalidArgumentException("Unknown payment event {$this->event}."),
        };

        return [
            'kind' => "payment.{$this->event}",
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'icon' => $icon,
            'tone' => $tone,
            'bookingId' => $booking->id,
            'paymentId' => $payment->id,
        ];
    }
}
