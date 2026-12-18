<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whole days a provider doesn't work, from start_date to end_date (both included). */
class ProviderDayOff extends Model
{
    protected $table = 'provider_days_off';

    protected $fillable = ['provider_id', 'start_date', 'end_date', 'reason'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    /** Days off that include $date ("YYYY-MM-DD"). */
    public function scopeCovering(Builder $query, string $date): void
    {
        $query->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date);
    }

    /** Days off that end today or later (Davao City time). */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereDate('end_date', '>=', now(Booking::TIMEZONE)->toDateString());
    }

    /** "Dec 24" or "Dec 24 – Dec 26" */
    public function label(): string
    {
        $start = $this->start_date->format('M j');

        return $this->start_date->equalTo($this->end_date) ? $start : $start.' – '.$this->end_date->format('M j');
    }

    public function toData(bool $withReason): array
    {
        return [
            'id' => $this->id,
            'start' => $this->start_date->format('Y-m-d'),
            'end' => $this->end_date->format('Y-m-d'),
            'label' => $this->label(),
            'reason' => $withReason ? $this->reason : null,
        ];
    }
}
