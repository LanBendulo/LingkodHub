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
        $isAuthor = $this->resident_id !== null && $request->user()?->residentProfile?->id === $this->resident_id;

        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'review' => $this->review,
            'createdAt' => $this->created_at?->toIso8601String(),
            'editedAt' => $this->edited_at?->toIso8601String(),
            // Only for the resident who wrote it: until when they can still change it.
            'editableUntil' => $isAuthor ? $this->editableUntil()->toIso8601String() : null,
            'canEdit' => $isAuthor && $this->isEditable(),
            'reply' => $this->replyData(),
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
