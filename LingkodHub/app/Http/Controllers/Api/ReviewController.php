<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsReviews;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ResidentProfile;
use App\Models\Review;
use App\Notifications\ReviewNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Reviews a resident writes for their completed bookings. All routes are resident-only. */
class ReviewController extends Controller
{
    use ListsReviews;

    /** Completed bookings the resident has not reviewed yet are listed in meta.awaitingReview. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $resident = $this->resident($request);

        $awaiting = Booking::query()
            ->with(['providerService.service', 'providerService.provider'])
            ->where('resident_id', $resident->id)
            ->where('status', Booking::STATUS_COMPLETED)
            ->whereDoesntHave('review')
            ->orderByDesc('booking_date')
            ->orderByDesc('id');

        return $this->listReviews($request, Review::query()->where('resident_id', $resident->id), [
            'awaitingReviewCount' => (clone $awaiting)->count(),
            'awaitingReview' => $awaiting->limit(5)->get()->map(fn (Booking $booking) => [
                'id' => $booking->id,
                'reference' => $booking->reference(),
                'date' => $booking->booking_date->format('Y-m-d'),
                'service' => $booking->providerService->service->name,
                'businessName' => $booking->providerService->provider->business_name,
            ])->values(),
        ]);
    }

    public function store(Request $request, Booking $booking): JsonResponse
    {
        $resident = $this->resident($request);
        abort_unless($booking->resident_id === $resident->id, 404);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'review' => ['nullable', 'string', 'max:1000'],
        ], [
            'rating.required' => 'Please choose a star rating.',
        ]);
        $text = trim((string) ($data['review'] ?? ''));

        $review = DB::transaction(function () use ($booking, $resident, $data, $text) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($locked->status !== Booking::STATUS_COMPLETED) {
                abort(409, 'You can only review a booking after the job is completed.');
            }
            if ($locked->review()->exists()) {
                abort(409, 'You have already reviewed this booking.');
            }

            $review = Review::create([
                'booking_id' => $locked->id,
                'resident_id' => $resident->id,
                'rating' => $data['rating'],
                'review' => $text !== '' ? $text : null,
            ]);

            // Lock the provider row so two reviews saved at once can't overwrite each other's totals.
            ProviderProfile::query()
                ->lockForUpdate()
                ->findOrFail($locked->providerService()->value('provider_id'))
                ->refreshRating();

            return $review;
        });

        $booking->providerService->provider->user?->notify(new ReviewNotification($review));

        return (new ReviewResource($review->load(self::REVIEW_RELATIONS)))
            ->additional(['message' => 'Thank you! Your review has been posted.'])
            ->response()
            ->setStatusCode(201);
    }

    private function resident(Request $request): ResidentProfile
    {
        $resident = $request->user()->residentProfile;
        abort_unless($resident, 403, 'Please complete your resident profile first.');

        return $resident;
    }
}
