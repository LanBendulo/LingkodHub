<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Service */
class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $average = $this->provider_services_avg_price;

        return [
            'id' => $this->id,
            'categoryId' => $this->category_id,
            'name' => $this->name,
            'description' => $this->description,
            'basePrice' => (float) $this->base_price,
            'minPrice' => (float) $this->min_price,
            'maxPrice' => (float) $this->max_price,
            // Average of providers' prices; null until providers offer this service.
            'averagePrice' => $average === null ? null : round((float) $average, 2),
            ...$this->pricingData(),
            'estimatedDuration' => $this->estimated_duration,
            'isActive' => $this->is_active,
        ];
    }
}
