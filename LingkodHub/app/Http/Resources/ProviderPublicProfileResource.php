<?php

namespace App\Http\Resources;

use App\Services\JobTimes;
use Illuminate\Http\Request;

/**
 * A provider's public profile page. Builds on the listing and adds the details
 * residents need to choose and book. Still no phone, email, address or documents.
 *
 * @mixin \App\Models\ProviderProfile
 */
class ProviderPublicProfileResource extends ProviderListingResource
{
    public function toArray(Request $request): array
    {
        $listing = parent::toArray($request);
        $marketPrices = $this->market_prices;
        $breakdown = $this->rating_breakdown;

        return array_merge($listing, [
            // Services quoted after an inspection don't count: their price is the inspection fee. Null if all are.
            'startingPrice' => $this->bookableServices->reject(fn ($ps) => $ps->service->isQuoteBased())
                ->min(fn ($ps) => (float) $ps->price),
            'bio' => $this->bio,
            // The viewer's own business: shown, but they can't book it.
            'isMine' => $request->user()?->id === $this->user_id,
            'introduction' => $this->introduction,
            'memberSince' => $this->created_at?->toIso8601String(),
            // Bookings are only taken in these barangays (the provider's own if they never listed any).
            'serviceAreas' => $this->serviceAreas->isNotEmpty()
                ? $this->serviceAreas->pluck('name')->sort()->values()
                : collect([$this->barangay?->name])->filter()->values(),
            'verifications' => [
                'approvedByAdmin' => $this->verification_status === 'approved',
                'identityVerified' => (bool) $this->identity_verified,
                'faceVerified' => (bool) $this->face_verified,
            ],
            'services' => $this->bookableServices->map(fn ($ps) => [
                'id' => $ps->id,
                'serviceId' => $ps->service_id,
                'name' => $ps->service->name,
                'description' => $ps->service->description,
                'category' => $ps->service->category?->name,
                'categorySlug' => $ps->service->category?->slug,
                'categoryIcon' => $ps->service->category?->icon,
                'estimatedDuration' => $ps->service->estimated_duration,
                'price' => (float) $ps->price,
                ...$ps->service->pricingData(),
                // How long a job keeps this provider busy (per unit), and their own usual time when they set one.
                'durationMinutes' => $ps->minutes(),
                'usualTime' => $ps->duration_minutes ? JobTimes::label($ps->minutes()) : null,
                'basePrice' => (float) $ps->service->base_price,
                'minPrice' => (float) $ps->service->min_price,
                'maxPrice' => (float) $ps->service->max_price,
                'averagePrice' => isset($marketPrices[$ps->service_id]) ? round((float) $marketPrices[$ps->service_id], 2) : null,
            ])->values(),
            'availability' => $this->availability->map(fn ($slot) => [
                'dayOfWeek' => $slot->day_of_week,
                'startTime' => substr($slot->start_time, 0, 5),
                'endTime' => substr($slot->end_time, 0, 5),
            ])->values(),
            // Upcoming whole days off (dates only: the reason is the provider's own).
            'daysOff' => $this->whenLoaded('daysOff', fn () => $this->daysOff->map->toData(false)->values()),
            'ratingBreakdown' => collect([5, 4, 3, 2, 1])
                ->mapWithKeys(fn ($stars) => [$stars => (int) ($breakdown[$stars] ?? 0)]),
            'recentReviews' => $this->recent_reviews->map(fn ($review) => [
                'id' => $review->id,
                'rating' => $review->rating,
                'review' => $review->review,
                'service' => $review->booking?->providerService?->service?->name,
                'reviewer' => $review->resident?->user
                    ? trim($review->resident->user->first_name.' '.mb_substr($review->resident->user->last_name, 0, 1).'.')
                    : 'LingkodHub resident',
                'createdAt' => $review->created_at?->toIso8601String(),
                'editedAt' => $review->edited_at?->toIso8601String(),
                'reply' => $review->replyData(),
            ])->values(),
            // The viewer's booking with this provider they can message about (residents only), or null.
            'messageBookingId' => $this->message_booking_id,
        ]);
    }
}
