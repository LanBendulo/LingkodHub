<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment for a booking: the service price plus the platform fee (kind 'booking').
 * If the price goes up after the resident already sent a GCash/Maya payment, the difference
 * is a second payment of kind 'extra' that goes through the same steps.
 *
 * Cash: the resident pays the provider on the spot and the provider confirms it.
 * GCash / Maya: the resident sends the money to LingkodHub's account and enters the
 * reference number; an admin checks it. LingkodHub later pays the provider out.
 * (A payment gateway such as PayMongo can be added later as another method that
 * confirms itself instead of waiting for an admin.)
 */
class Payment extends Model
{
    public const METHODS = ['cash', 'gcash', 'maya'];

    public const EWALLETS = ['gcash', 'maya'];

    public const METHOD_LABELS = ['cash' => 'Cash', 'gcash' => 'GCash', 'maya' => 'Maya'];

    public const KIND_BOOKING = 'booking';

    public const KIND_EXTRA = 'extra';   // the difference after a price increase

    // Status column
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const REFUNDED = 'refunded';

    // Stages shown to people (worked out from status, method and the booking)
    public const STAGE_AWAITING_PAYMENT = 'awaiting-payment'; // e-wallet: resident has not sent it yet
    public const STAGE_FOR_VERIFICATION = 'for-verification'; // e-wallet: reference sent, admin to check
    public const STAGE_CASH_DUE = 'cash-due';                 // cash: to be paid to the provider
    public const STAGE_PAID = 'paid';
    public const STAGE_REFUND_DUE = 'refund-due';             // paid, but the booking was cancelled
    public const STAGE_REFUNDED = 'refunded';
    public const STAGE_FAILED = 'failed';                     // booking closed before payment

    protected $fillable = [
        'booking_id', 'kind', 'amount', 'payment_method', 'reference_number', 'submitted_at', 'status', 'paid_at',
        'confirmed_by', 'remarks', 'refunded_at', 'refund_reference', 'refunded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isExtra(): bool
    {
        return $this->kind === self::KIND_EXTRA;
    }

    /** Sent by the resident (paid, or waiting for an admin to check it). */
    public function isSent(): bool
    {
        return $this->status === self::PAID || ($this->status === self::PENDING && $this->submitted_at !== null);
    }

    public function isEwallet(): bool
    {
        return in_array($this->payment_method, self::EWALLETS, true);
    }

    public function methodLabel(): string
    {
        return self::METHOD_LABELS[$this->payment_method] ?? $this->payment_method;
    }

    /** Receipt number shown to people, e.g. RCPT-000042. */
    public function receiptNumber(): string
    {
        return 'RCPT-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function stage(?Booking $booking = null): string
    {
        $booking ??= $this->booking;
        $closed = in_array($booking?->status, Booking::CLOSED_STATUSES, true);

        return match ($this->status) {
            self::PAID => $closed ? self::STAGE_REFUND_DUE : self::STAGE_PAID,
            self::REFUNDED => self::STAGE_REFUNDED,
            self::FAILED => self::STAGE_FAILED,
            default => match (true) {
                $this->submitted_at !== null => self::STAGE_FOR_VERIFICATION,
                $this->isEwallet() => self::STAGE_AWAITING_PAYMENT,
                default => self::STAGE_CASH_DUE,
            },
        };
    }

    /** E-wallet payments sent by residents and waiting for an admin to check them. */
    public function scopeForVerification(Builder $query): void
    {
        $query->where('status', self::PENDING)->whereNotNull('submitted_at');
    }

    /** Paid payments whose booking was cancelled: the resident is owed their money back. */
    public function scopeRefundDue(Builder $query): void
    {
        $query->where('status', self::PAID)
            ->whereHas('booking', fn ($q) => $q->whereIn('status', Booking::CLOSED_STATUSES));
    }
}
