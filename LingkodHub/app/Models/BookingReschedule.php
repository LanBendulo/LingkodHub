<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A new date/time for a booking. After the provider accepts, one side asks and the other
 * accepts or declines; before that, the resident changes it directly ('changed').
 */
class BookingReschedule extends Model
{
    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';
    public const WITHDRAWN = 'withdrawn';
    public const EXPIRED = 'expired';   // the proposed time passed, or the booking closed or started first
    public const CHANGED = 'changed';   // the resident changed a request the provider had not accepted yet

    protected $fillable = [
        'booking_id', 'requested_by', 'requested_by_role', 'previous_date', 'previous_time',
        'proposed_date', 'proposed_time', 'reason', 'status', 'response_note', 'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_date' => 'date:Y-m-d',
            'proposed_date' => 'date:Y-m-d',
            'responded_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** "Dec 18 at 9:00 AM → Dec 19 at 2:00 PM", for notifications. */
    public function summary(): string
    {
        $format = fn ($date, $time) => $date->format('M j').' at '.date('g:i A', strtotime($time));

        return $format($this->previous_date, $this->previous_time).' → '.$format($this->proposed_date, $this->proposed_time);
    }

    public function toData(): array
    {
        return [
            'id' => $this->id,
            'requestedBy' => $this->requested_by_role,
            'previousDate' => $this->previous_date->format('Y-m-d'),
            'previousTime' => substr($this->previous_time, 0, 5),
            'proposedDate' => $this->proposed_date->format('Y-m-d'),
            'proposedTime' => substr($this->proposed_time, 0, 5),
            'reason' => $this->reason,
            'status' => $this->status,
            'responseNote' => $this->response_note,
            'createdAt' => $this->created_at?->toIso8601String(),
            'respondedAt' => $this->responded_at?->toIso8601String(),
        ];
    }
}
