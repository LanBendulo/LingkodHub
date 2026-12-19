<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A provider as residents see it in search results. Public information only.
 *
 * @mixin \App\Models\ProviderProfile
 */
class ProviderListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $owner = $this->user;
        $photo = $this->logo ?: $owner->profile_photo;

        return [
            'id' => $this->id,
            'businessName' => $this->business_name,
            // The old name for a while after a rename, so residents still recognise the business.
            'formerName' => $this->formerName(),
            // First name and last initial only, e.g. "Maria S."
            'ownerName' => trim($owner->first_name.' '.mb_substr($owner->last_name, 0, 1).'.'),
            'photo' => $photo ? '/storage/'.$photo : null,
            'barangay' => $this->barangay?->name,
            'isVerified' => $this->verification_status === 'approved',
            'averageRating' => (float) $this->average_rating,
            'totalReviews' => $this->total_reviews,
            'completedJobs' => (int) ($this->completed_jobs ?? 0),
            'experienceYears' => $this->experience_years,
            // Cheapest service with a set price (inspection fees don't count); null if every match is quote-based.
            'startingPrice' => $this->when(array_key_exists('starting_price', $this->getAttributes()),
                fn () => $this->starting_price === null ? null : (float) $this->starting_price),
            'services' => $this->bookableServices->map(fn ($ps) => [
                'id' => $ps->id,
                'serviceId' => $ps->service_id,
                'name' => $ps->service->name,
                'category' => $ps->service->category?->name,
                'price' => (float) $ps->price,
                ...$ps->service->pricingData(),
            ])->values(),
        ];
    }
}
