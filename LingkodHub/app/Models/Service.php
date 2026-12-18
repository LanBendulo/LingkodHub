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
        'price_unit', 'max_quantity', 'estimated_duration', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'min_price' => 'decimal:2',
            'max_price' => 'decimal:2',
            'max_quantity' => 'integer',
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
        return $this->price_unit !== null && $this->price_unit !== '';
    }

    /** How the price is counted, for API output: per job, or per unit with the most a resident can book at once. */
    public function pricingData(): array
    {
        return self::unitFields($this->price_unit, $this->max_quantity);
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

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
