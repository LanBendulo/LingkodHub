<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A new service price the provider proposed while working, and the resident's answer.
 * kind 'quote': the price for the whole repair after an inspection (quote-based bookings);
 * kind 'change': extra work or parts on a job that already has its price.
 *
 * The proposed price is labour plus parts (labor_price, and parts: [{name, quantity, price}] with price per piece),
 * so the resident sees what they approve. Proposals made before the breakdown existed have neither.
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

    /** Most part lines on one proposal. */
    public const MAX_PARTS = 20;

    protected $fillable = [
        'booking_id', 'kind', 'proposed_by', 'previous_price', 'proposed_price', 'labor_price', 'parts', 'reason', 'status', 'response_note', 'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_price' => 'decimal:2',
            'proposed_price' => 'decimal:2',
            'labor_price' => 'decimal:2',
            'parts' => 'array',
            'responded_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return array<int, array{name: string, quantity: int, price: float, amount: float}> */
    public function partLines(): array
    {
        return array_map(fn (array $part) => [
            'name' => (string) $part['name'],
            'quantity' => (int) $part['quantity'],
            'price' => (float) $part['price'],
            'amount' => round((int) $part['quantity'] * (float) $part['price'], 2),
        ], $this->parts ?? []);
    }

    public function partsTotal(): float
    {
        return round(array_sum(array_column($this->partLines(), 'amount')), 2);
    }

    public function hasBreakdown(): bool
    {
        return $this->labor_price !== null;
    }

    public function toData(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind ?? self::KIND_CHANGE,
            'previousPrice' => (float) $this->previous_price,
            'proposedPrice' => (float) $this->proposed_price,
            'difference' => round((float) $this->proposed_price - (float) $this->previous_price, 2),
            // Labour and parts (null for proposals made before the breakdown existed).
            'labor' => $this->hasBreakdown() ? (float) $this->labor_price : null,
            'parts' => $this->hasBreakdown() ? $this->partLines() : null,
            'partsTotal' => $this->hasBreakdown() ? $this->partsTotal() : null,
            'reason' => $this->reason,
            'status' => $this->status,
            'responseNote' => $this->response_note,
            'createdAt' => $this->created_at?->toIso8601String(),
            'respondedAt' => $this->responded_at?->toIso8601String(),
        ];
    }
}
