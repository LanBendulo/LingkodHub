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

/**
 * Reviews a resident writes for their completed bookings. All routes are resident-only.
 * A review can be edited for Review::EDIT_DAYS days after posting; it can't be deleted.
 */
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

        [$data, $text] = $this->validated($request);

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

            $this->refreshProviderRating($locked);

            return $review;
        });

        $booking->providerService->provider->user?->notify(new ReviewNotification($review));

        return (new ReviewResource($review->load(self::REVIEW_RELATIONS)))
            ->additional(['message' => 'Thank you! Your review has been posted.'])
            ->response()
            ->setStatusCode(201);
    }

    /** Changes the rating and words of the resident's own review, within the edit window. */
    public function update(Request $request, Review $review): JsonResponse
    {
        $resident = $this->resident($request);
        abort_unless($review->resident_id === $resident->id, 404);

        [$data, $text] = $this->validated($request);
        $newText = $text !== '' ? $text : null;

        $result = DB::transaction(function () use ($review, $data, $newText) {
            $locked = Review::query()->lockForUpdate()->findOrFail($review->id);

            if (! $locked->isEditable()) {
                abort(409, 'Reviews can only be edited within '.Review::EDIT_DAYS.' days of posting.');
            }
            if ($locked->rating === (int) $data['rating'] && $locked->review === $newText) {
                return [$locked, false];
            }

            $locked->update(['rating' => $data['rating'], 'review' => $newText, 'edited_at' => now()]);
            $this->refreshProviderRating($locked->booking);

            return [$locked, true];
        });
        [$review, $changed] = $result;

        if ($changed) {
            $review->booking->providerService->provider->user?->notify(new ReviewNotification($review, edited: true));
        }

        return (new ReviewResource($review->load(self::REVIEW_RELATIONS)))
            ->additional(['message' => $changed ? 'Your review has been updated.' : 'Nothing changed in your review.'])
            ->response();
    }

    /** @return array{0: array, 1: string} the validated input and the trimmed review text */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'review' => ['nullable', 'string', 'max:'.Review::MAX_LENGTH],
        ], [
            'rating.required' => 'Please choose a star rating.',
        ]);

        return [$data, trim((string) ($data['review'] ?? ''))];
    }

    /** Lock the provider row so two reviews saved at once can't overwrite each other's totals. */
    private function refreshProviderRating(Booking $booking): void
    {
        ProviderProfile::query()
            ->lockForUpdate()
            ->findOrFail($booking->providerService()->value('provider_id'))
            ->refreshRating();
    }

    private function resident(Request $request): ResidentProfile
    {
        $resident = $request->user()->residentProfile;
        abort_unless($resident, 403, 'Please complete your resident profile first.');

        return $resident;
    }
}
