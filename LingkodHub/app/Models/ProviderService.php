<?php

namespace App\Models;

use App\Services\JobTimes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderService extends Model
{
    protected $fillable = ['provider_id', 'service_id', 'price', 'duration_minutes', 'experience', 'is_available'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_available' => 'boolean',
            'duration_minutes' => 'integer',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * How long one job (one unit, for per-unit services) keeps this provider busy: their own usual time, kept
     * inside the allowed range for the catalogue time, or the catalogue time when they haven't set one.
     */
    public function minutes(): int
    {
        $base = (int) $this->service->duration_minutes;

        return $this->duration_minutes ? JobTimes::clamp($base, $this->duration_minutes) : $base;
    }

    /** How long a booking of $quantity keeps the provider busy. */
    public function jobMinutes(int $quantity = 1): int
    {
        return $this->minutes() * ($this->service->isPerUnit() ? max(1, $quantity) : 1);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
