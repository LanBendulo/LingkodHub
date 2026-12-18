<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a resident's payment that LingkodHub sends back while the job still counts as done
 * (see PaymentService::settleOverpayment). It comes out of the provider's share: LingkodHub keeps its fee.
 * On a cash job the provider kept the money, so the refund is charged to their balance (see ProviderBalance).
 *
 * Due until an admin sends it and records it (refunded_at).
 */
class Refund extends Model
{
    public const SOURCE_DISPUTE = 'dispute';           // an admin settled a reported problem by taking an amount off

    public const SOURCE_PRICE_CHANGE = 'price-change'; // the price went down after the resident had paid

    public const SOURCE_LABELS = [
        self::SOURCE_DISPUTE => 'Reported problem settled',
        self::SOURCE_PRICE_CHANGE => 'Price lowered after payment',
    ];

    public const DUE = 'refund-due';

    public const SENT = 'refunded';

    protected $fillable = ['booking_id', 'amount', 'source', 'reason', 'created_by', 'refunded_at', 'refund_reference', 'refunded_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'refunded_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function scopeDue(Builder $query): void
    {
        $query->whereNull('refunded_at');
    }

    /** Uses the same stage names as payments ('refund-due', 'refunded'), so the same badges work. */
    public function stage(): string
    {
        return $this->refunded_at ? self::SENT : self::DUE;
    }

    public function sourceLabel(): string
    {
        return self::SOURCE_LABELS[$this->source] ?? $this->source;
    }

    /** What residents and providers see on the booking. */
    public function toData(): array
    {
        return [
            'id' => $this->id,
            'amount' => (float) $this->amount,
            'source' => $this->source,
            'sourceLabel' => $this->sourceLabel(),
            'reason' => $this->reason,
            'stage' => $this->stage(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'refundedAt' => $this->refunded_at?->toIso8601String(),
            'refundReference' => $this->refund_reference,
        ];
    }
}
