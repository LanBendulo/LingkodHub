<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Review extends Model
{
    /** Residents can change their rating and words for this many days after posting. */
    public const EDIT_DAYS = 30;

    public const MAX_LENGTH = 1000;

    protected $fillable = ['booking_id', 'resident_id', 'rating', 'review', 'edited_at', 'reply', 'replied_at', 'reply_edited_at'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'edited_at' => 'datetime',
            'replied_at' => 'datetime',
            'reply_edited_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(ResidentProfile::class, 'resident_id');
    }

    /** Reviews of bookings for any of this provider's services. */
    public function scopeForProvider(Builder $query, int $providerId): void
    {
        $query->whereHas('booking.providerService', fn ($q) => $q->where('provider_id', $providerId));
    }

    /** Last moment the resident can still edit the review. */
    public function editableUntil(): Carbon
    {
        return $this->created_at->copy()->addDays(self::EDIT_DAYS);
    }

    public function isEditable(): bool
    {
        return now()->lessThanOrEqualTo($this->editableUntil());
    }

    /** The provider's public reply, or null. */
    public function replyData(): ?array
    {
        if ($this->reply === null) {
            return null;
        }

        return [
            'text' => $this->reply,
            'repliedAt' => $this->replied_at?->toIso8601String(),
            'editedAt' => $this->reply_edited_at?->toIso8601String(),
        ];
    }
}
