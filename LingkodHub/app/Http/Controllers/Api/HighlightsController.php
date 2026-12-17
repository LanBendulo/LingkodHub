<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Real figures and the latest written reviews for the public landing page.
 * Public: no names beyond "Juan D.", no contact details, only listed providers.
 */
class HighlightsController extends Controller
{
    private const REVIEWS = 3;

    public function __invoke(): JsonResponse
    {
        $listed = ProviderProfile::query()->listed()->select('id');
        $rating = Review::query()->toBase()->selectRaw('COUNT(*) AS total, AVG(rating) AS average')->first();

        $reviews = Review::query()
            ->whereNotNull('review')
            ->whereRaw("TRIM(review) <> ''")
            ->whereHas('booking.providerService.provider', fn ($q) => $q->listed())
            ->with(['resident.user', 'booking.providerService.service', 'booking.providerService.provider'])
            ->latest()
            ->latest('id')
            ->limit(self::REVIEWS)
            ->get()
            ->map(fn (Review $review) => [
                'id' => $review->id,
                'rating' => (int) $review->rating,
                'review' => Str::limit($review->review, 280),
                'reviewer' => $review->resident?->user
                    ? trim($review->resident->user->first_name.' '.mb_substr($review->resident->user->last_name, 0, 1).'.')
                    : 'LingkodHub resident',
                'service' => $review->booking?->providerService?->service?->name,
                'provider' => $review->booking?->providerService?->provider?->business_name,
                'createdAt' => $review->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => [
            'providers' => ProviderProfile::query()->listed()->count(),
            'completedJobs' => Booking::where('status', Booking::STATUS_COMPLETED)->count(),
            'barangaysServed' => DB::table('provider_service_areas')
                ->whereIn('provider_id', $listed)
                ->distinct()
                ->count('barangay_id'),
            'rating' => [
                'average' => $rating->total ? round((float) $rating->average, 1) : null,
                'count' => (int) $rating->total,
            ],
            'reviews' => $reviews,
        ]]);
    }
}
