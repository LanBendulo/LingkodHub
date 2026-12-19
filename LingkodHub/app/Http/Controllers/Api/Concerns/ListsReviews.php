<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Http\Resources\ReviewResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Shared review list for residents (reviews they wrote) and providers (reviews they got).
 * Filters: ?rating=1..5, ?replied=yes|no (has a provider reply), ?sort=newest|oldest|highest|lowest, ?per_page.
 * meta.summary has the average, total, count per star and reviews in the last 30 days (all ignoring filters).
 */
trait ListsReviews
{
    protected const REVIEW_RELATIONS = [
        'booking.providerService.service.category', 'booking.providerService.provider.user', 'resident.user',
    ];

    protected function listReviews(Request $request, Builder $scope, array $extraMeta = []): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'replied' => ['nullable', Rule::in(['yes', 'no'])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'highest', 'lowest'])],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $breakdown = (clone $scope)->toBase()->groupBy('rating')->selectRaw('rating, count(*) as total')->pluck('total', 'rating');
        $total = (int) $breakdown->sum();
        $average = $total ? $breakdown->reduce(fn ($sum, $count, $rating) => $sum + $rating * $count, 0) / $total : 0;
        $recent = (clone $scope)->where('reviews.created_at', '>=', now()->subDays(30))->count();

        $query = (clone $scope)->with(self::REVIEW_RELATIONS)
            ->when($filters['rating'] ?? null, fn (Builder $q, int $rating) => $q->where('rating', $rating))
            ->when($filters['replied'] ?? null, fn (Builder $q, string $replied) => $replied === 'yes' ? $q->whereNotNull('reply') : $q->whereNull('reply'));

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('created_at'),
            'highest' => $query->orderByDesc('rating')->orderByDesc('created_at'),
            'lowest' => $query->orderBy('rating')->orderByDesc('created_at'),
            default => $query->orderByDesc('created_at'),
        };
        $query->orderByDesc('id');

        return ReviewResource::collection($query->paginate($filters['per_page'] ?? 10)->withQueryString())
            ->additional(['meta' => [
                'summary' => [
                    'averageRating' => round($average, 2),
                    'totalReviews' => $total,
                    'last30Days' => $recent,
                    'breakdown' => collect([5, 4, 3, 2, 1])
                        ->mapWithKeys(fn ($star) => [$star => (int) ($breakdown[$star] ?? 0)]),
                ],
                ...$extraMeta,
            ]]);
    }
}
