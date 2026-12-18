<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A problem a resident reported instead of confirming the job was done. An admin resolves it. */
class BookingDispute extends Model
{
    public const OPEN = 'open';

    public const RESOLVED = 'resolved';

    public const REASONS = [
        'not-done' => 'The job was not done',
        'unfinished' => 'The job is unfinished',
        'poor-quality' => 'Poor quality of work',
        'damage' => 'Something was damaged',
        'overcharged' => 'Asked to pay more than agreed',
        'other' => 'Something else',
    ];

    /** How an admin can close it: the job counts as done, or the booking is cancelled. */
    public const RESOLUTIONS = [Booking::STATUS_COMPLETED, Booking::STATUS_CANCELLED];

    protected $fillable = [
        'booking_id', 'reported_by', 'reason', 'details', 'status', 'resolution', 'resolution_notes', 'price_reduction', 'resolved_by', 'resolved_at',
    ];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime', 'price_reduction' => 'decimal:2'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    /** Shape shared by the booking pages and the admin Disputes page. */
    public function toData(): array
    {
        return [
            'id' => $this->id,
            'reason' => $this->reason,
            'reasonLabel' => $this->reasonLabel(),
            'details' => $this->details,
            'status' => $this->status,
            'resolution' => $this->resolution,
            'resolutionNotes' => $this->resolution_notes,
            'priceReduction' => $this->price_reduction === null ? null : (float) $this->price_reduction,
            'createdAt' => $this->created_at?->toIso8601String(),
            'resolvedAt' => $this->resolved_at?->toIso8601String(),
        ];
    }
}
