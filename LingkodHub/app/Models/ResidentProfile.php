<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResidentProfile extends Model
{
    protected $fillable = [
        'user_id', 'barangay_id', 'address', 'city', 'province', 'postal_code', 'latitude', 'longitude',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'resident_id');
    }

    /** Accepted jobs this resident cancelled less than 24 hours before they were due. */
    public function lateCancellationCount(): int
    {
        return $this->bookings()->where('late_cancellation', true)->where('cancelled_by', 'resident')->count();
    }
}
