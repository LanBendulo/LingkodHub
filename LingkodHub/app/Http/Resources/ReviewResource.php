<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resident's review of a completed booking. The reviewer is shown as first name
 * and last initial, the same as on the public provider profile.
 *
 * @mixin \App\Models\Review
 */
class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $booking = $this->booking;
        $providerService = $booking->providerService;
        $provider = $providerService->provider;
        $providerOwner = $provider->user;
        $reviewer = $this->resident?->user;

        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'review' => $this->review,
            'createdAt' => $this->created_at?->toIso8601String(),
            'reviewer' => $reviewer
                ? trim($reviewer->first_name.' '.mb_substr($reviewer->last_name, 0, 1).'.')
                : null,
            'booking' => [
                'id' => $booking->id,
                'reference' => $booking->reference(),
                'date' => $booking->booking_date->format('Y-m-d'),
                'service' => $providerService->service->name,
                'categoryIcon' => $providerService->service->category?->icon,
            ],
            'provider' => [
                'id' => $provider->id,
                'businessName' => $provider->business_name,
                'photo' => ($provider->logo ?: $providerOwner->profile_photo) ? '/storage/'.($provider->logo ?: $providerOwner->profile_photo) : null,
            ],
        ];
    }
}
