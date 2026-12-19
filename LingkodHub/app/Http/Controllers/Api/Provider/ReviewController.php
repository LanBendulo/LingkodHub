<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Api\Concerns\ListsReviews;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Notifications\ReviewReplyNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * Reviews residents left for the logged-in provider, and the provider's public replies.
 * One reply per review; the provider can change or remove it at any time. Provider-only.
 */
class ReviewController extends Controller
{
    use ListsReviews;

    public function index(Request $request): AnonymousResourceCollection
    {
        $provider = $this->provider($request);
        $scope = Review::query()->forProvider($provider->id);

        return $this->listReviews($request, $scope, [
            'awaitingReplyCount' => (clone $scope)->whereNull('reply')->count(),
        ]);
    }

    /** Posts the reply, or replaces the one already there. */
    public function reply(Request $request, Review $review): JsonResponse
    {
        $this->ownReview($request, $review);

        $data = $request->validate([
            'reply' => ['required', 'string', 'max:'.Review::MAX_LENGTH],
        ], [
            'reply.required' => 'Write your reply first.',
        ]);
        $text = trim($data['reply']);
        if (mb_strlen($text) < 2) {
            return response()->json([
                'message' => 'Write your reply first.',
                'errors' => ['reply' => ['Write your reply first.']],
            ], 422);
        }

        [$review, $first, $changed] = DB::transaction(function () use ($review, $text) {
            $locked = Review::query()->lockForUpdate()->findOrFail($review->id);
            $first = $locked->reply === null;
            if ($locked->reply === $text) {
                return [$locked, false, false];
            }

            $locked->update($first
                ? ['reply' => $text, 'replied_at' => now(), 'reply_edited_at' => null]
                : ['reply' => $text, 'reply_edited_at' => now()]);

            return [$locked, $first, true];
        });

        // Only the first reply notifies the resident; later wording changes don't.
        if ($first) {
            $review->resident?->user?->notify(new ReviewReplyNotification($review));
        }

        return (new ReviewResource($review->load(self::REVIEW_RELATIONS)))
            ->additional(['message' => match (true) {
                $first => 'Your reply has been posted.',
                $changed => 'Your reply has been updated.',
                default => 'Nothing changed in your reply.',
            }])
            ->response()
            ->setStatusCode($first ? 201 : 200);
    }

    public function destroyReply(Request $request, Review $review): JsonResponse
    {
        $this->ownReview($request, $review);

        $review->update(['reply' => null, 'replied_at' => null, 'reply_edited_at' => null]);

        return (new ReviewResource($review->load(self::REVIEW_RELATIONS)))
            ->additional(['message' => 'Your reply has been removed.'])
            ->response();
    }

    private function provider(Request $request): ProviderProfile
    {
        $provider = $request->user()->providerProfile;
        abort_unless($provider, 403, 'Provider profile not found.');

        return $provider;
    }

    /** 404 unless the review is about one of this provider's jobs. */
    private function ownReview(Request $request, Review $review): void
    {
        $provider = $this->provider($request);
        abort_unless(Review::query()->forProvider($provider->id)->whereKey($review->id)->exists(), 404);
    }
}
