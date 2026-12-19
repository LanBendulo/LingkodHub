<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Service extends Model
{
    protected $fillable = [
        'category_id', 'name', 'description', 'base_price', 'min_price', 'max_price',
        'inspection_min_price', 'inspection_max_price', 'price_unit', 'max_quantity', 'estimated_duration', 'duration_minutes', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'min_price' => 'decimal:2',
            'max_price' => 'decimal:2',
            'inspection_min_price' => 'decimal:2',
            'inspection_max_price' => 'decimal:2',
            'max_quantity' => 'integer',
            'duration_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    public function providerServices(): HasMany
    {
        return $this->hasMany(ProviderService::class);
    }

    public function isPerUnit(): bool
    {
        // A quote-based service is never per unit: the inspection is one visit.
        return ! $this->isQuoteBased() && $this->price_unit !== null && $this->price_unit !== '';
    }

    /** Booked as an inspection first; the provider sends a quote for the repair on site. */
    public function isQuoteBased(): bool
    {
        return $this->inspection_min_price !== null;
    }

    /**
     * The range a provider's own price must be in: the inspection fee for quote-based services,
     * otherwise the usual price of the job (per unit for per-unit services).
     *
     * @return array{0: float, 1: float}
     */
    public function providerPriceRange(): array
    {
        return $this->isQuoteBased()
            ? [(float) $this->inspection_min_price, (float) $this->inspection_max_price]
            : [(float) $this->min_price, (float) $this->max_price];
    }

    /** How long a booking keeps the provider busy: the service's duration, times the units for per-unit services. */
    public function jobMinutes(int $quantity = 1): int
    {
        return (int) $this->duration_minutes * ($this->isPerUnit() ? max(1, $quantity) : 1);
    }

    /**
     * How the price is counted, for API output: 'job' (one price), 'unit' (per item, with the most a resident
     * can book at once) or 'quote' (the provider's price is an inspection fee; the repair is quoted on site,
     * usually within minPrice-maxPrice).
     */
    public function pricingData(): array
    {
        return [
            'pricing' => $this->isQuoteBased() ? 'quote' : ($this->isPerUnit() ? 'unit' : 'job'),
            ...self::unitFields($this->isPerUnit() ? $this->price_unit : null, $this->max_quantity),
            'inspectionMinPrice' => $this->isQuoteBased() ? (float) $this->inspection_min_price : null,
            'inspectionMaxPrice' => $this->isQuoteBased() ? (float) $this->inspection_max_price : null,
            // The longer end of estimatedDuration, per unit for per-unit services: how long a booking blocks the provider.
            'durationMinutes' => (int) $this->duration_minutes,
        ];
    }

    public static function unitFields(?string $unit, ?int $maxQuantity = null): array
    {
        $unit = $unit ?: null;

        return [
            'priceUnit' => $unit,
            'priceUnitPlural' => $unit ? Str::plural($unit) : null,
            'maxQuantity' => $unit ? ($maxQuantity ?: 1) : 1,
        ];
    }

    /** "45–60 mins", "1–2 hours", "45 mins–1 hour", "1.5–3 hours" or "1 hour", in the catalogue's style. */
    public static function durationLabel(int $from, int $to): string
    {
        $part = function (int $minutes): array {
            if ($minutes < 60) {
                return [(string) $minutes, 'mins'];
            }
            $hours = rtrim(rtrim(number_format($minutes / 60, 1, '.', ''), '0'), '.');

            return [$hours, $minutes === 60 ? 'hour' : 'hours'];
        };
        [$a, $aUnit] = $part($from);
        [$b, $bUnit] = $part($to);

        if ($from >= $to) {
            return "{$b} {$bUnit}";
        }
        if ($aUnit === $bUnit || ($aUnit !== 'mins' && $bUnit !== 'mins')) {
            return "{$a}–{$b} {$bUnit}";
        }

        return "{$a} {$aUnit}–{$b} {$bUnit}";
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
