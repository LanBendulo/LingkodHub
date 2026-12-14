<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $fillable = ['booking_id', 'resident_id', 'rating', 'review'];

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
}
