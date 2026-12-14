<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'resident_id', 'provider_service_id', 'barangay_id', 'booking_date', 'booking_time', 'address',
        'latitude', 'longitude', 'platform_fee', 'total_amount', 'notes', 'status', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'platform_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(ResidentProfile::class, 'resident_id');
    }

    public function providerService(): BelongsTo
    {
        return $this->belongsTo(ProviderService::class);
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
