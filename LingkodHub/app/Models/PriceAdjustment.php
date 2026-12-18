<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A new service price the provider proposed while working, and the resident's answer.
 * kind 'quote': the price for the whole repair after an inspection (quote-based bookings);
 * kind 'change': extra work or parts on a job that already has its price.
 */
class PriceAdjustment extends Model
{
    public const KIND_CHANGE = 'change';

    public const KIND_QUOTE = 'quote';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** Highest service price a provider can propose. */
    public const MAX_PRICE = 100000;

    protected $fillable = [
        'booking_id', 'kind', 'proposed_by', 'previous_price', 'proposed_price', 'reason', 'status', 'response_note', 'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_price' => 'decimal:2',
            'proposed_price' => 'decimal:2',
            'responded_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function toData(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind ?? self::KIND_CHANGE,
            'previousPrice' => (float) $this->previous_price,
            'proposedPrice' => (float) $this->proposed_price,
            'difference' => round((float) $this->proposed_price - (float) $this->previous_price, 2),
            'reason' => $this->reason,
            'status' => $this->status,
            'responseNote' => $this->response_note,
            'createdAt' => $this->created_at?->toIso8601String(),
            'respondedAt' => $this->responded_at?->toIso8601String(),
        ];
    }
}
