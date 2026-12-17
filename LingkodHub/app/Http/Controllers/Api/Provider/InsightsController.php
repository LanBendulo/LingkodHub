<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Services\ProviderBalance;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The provider's dashboard and business analytics, from their real bookings and reviews.
 *
 * "Earnings" here means the service price of completed jobs (what the resident paid minus
 * LingkodHub's platform fee), counted on the job's date.
 */
class InsightsController extends Controller
{
    use ListsBookings;

    private const RANGES = ['7d' => 7, '30d' => 30, '90d' => 90, '365d' => 365];

    public function dashboard(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        $range = $request->validate(['range' => ['nullable', Rule::in(['7d', '30d', '90d'])]])['range'] ?? '30d';
        $today = now(Booking::TIMEZONE)->toDateString();
        $since = $this->since($range);
        $scope = fn () => Booking::query()->forProvider($provider->id);

        $todayJobs = $scope()->whereDate('booking_date', $today)
            ->whereIn('status', [...Booking::BUSY_STATUSES, Booking::STATUS_FOR_CONFIRMATION, Booking::STATUS_DISPUTED, Booking::STATUS_COMPLETED])
            ->with(self::LIST_RELATIONS)->orderBy('booking_time')->orderBy('id')->get();
        $pending = $scope()->where('status', Booking::STATUS_PENDING)
            ->with(self::LIST_RELATIONS)->orderBy('booking_date')->orderBy('booking_time')->limit(5)->get();
        $upcoming = $scope()->whereIn('status', Booking::UPCOMING_STATUSES)->whereDate('booking_date', '>', $today)
            ->with(self::LIST_RELATIONS)->orderBy('booking_date')->orderBy('booking_time')->limit(5)->get();
        $completed = $this->completedSince($provider, $since);

        return response()->json(['data' => [
            'range' => $range,
            'counts' => [
                'pending' => $scope()->where('status', Booking::STATUS_PENDING)->count(),
                'today' => $todayJobs->count(),
                'upcoming' => $scope()->whereIn('status', Booking::UPCOMING_STATUSES)->whereDate('booking_date', '>=', $today)->count(),
                'inProgress' => $scope()->where('status', Booking::STATUS_IN_PROGRESS)->count(),
                'awaitingConfirmation' => $scope()->where('status', Booking::STATUS_FOR_CONFIRMATION)->count(),
            ],
            'period' => [
                'requests' => $scope()->where('bookings.created_at', '>=', $since->utc())->count(),
                'completedJobs' => $completed->count(),
                'earnings' => round($completed->sum(fn (Booking $b) => $b->servicePrice()), 2),
            ],
            'rating' => ['average' => (float) $provider->average_rating, 'total' => $provider->total_reviews],
            'balance' => ProviderBalance::for($provider)['balance'],
            'today' => BookingResource::collection($todayJobs),
            'pendingRequests' => BookingResource::collection($pending),
            'upcoming' => BookingResource::collection($upcoming),
        ]]);
    }

    public function analytics(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        $range = $request->validate(['range' => ['nullable', Rule::in(['30d', '90d', '365d'])]])['range'] ?? '30d';
        $since = $this->since($range);
        $scope = fn () => Booking::query()->forProvider($provider->id);

        // Requests made in the period, by where they ended up.
        $requests = $scope()->where('bookings.created_at', '>=', $since->utc())->get(['bookings.id', 'status', 'cancelled_by', 'late_cancellation']);
        $byStatus = $requests->countBy('status');
        $acceptedIds = BookingStatusHistory::query()->whereIn('booking_id', $requests->pluck('id'))
            ->where('status', Booking::STATUS_CONFIRMED)->distinct()->pluck('booking_id');
        $answered = $acceptedIds->count() + ($byStatus[Booking::STATUS_DECLINED] ?? 0) + ($byStatus[Booking::STATUS_EXPIRED] ?? 0);
        $accepted = $requests->whereIn('id', $acceptedIds);
        $acceptedDone = $accepted->whereIn('status', [Booking::STATUS_COMPLETED, Booking::STATUS_CANCELLED, Booking::STATUS_NO_SHOW]);

        $completed = $this->completedSince($provider, $since)->load(['providerService.service.category', 'review']);
        $earnings = round($completed->sum(fn (Booking $b) => $b->servicePrice()), 2);

        // Residents who came back: two or more completed jobs with this provider (all time).
        $repeat = $scope()->where('status', Booking::STATUS_COMPLETED)
            ->toBase()->select('resident_id')->groupBy('resident_id')->havingRaw('count(*) >= 2')->get()->count();
        $customers = $scope()->where('status', Booking::STATUS_COMPLETED)->distinct()->count('resident_id');

        $reviews = Review::query()->forProvider($provider->id);
        $breakdown = (clone $reviews)->groupBy('rating')->selectRaw('rating, count(*) as total')->pluck('total', 'rating');

        return response()->json(['data' => [
            'range' => $range,
            'totals' => [
                'requests' => $requests->count(),
                'accepted' => $acceptedIds->count(),
                'declined' => $byStatus[Booking::STATUS_DECLINED] ?? 0,
                'expired' => $byStatus[Booking::STATUS_EXPIRED] ?? 0,
                'cancelledByResident' => $requests->where('status', Booking::STATUS_CANCELLED)->where('cancelled_by', 'resident')->count(),
                'cancelledByYou' => $requests->where('status', Booking::STATUS_CANCELLED)->where('cancelled_by', 'provider')->count(),
                'lateCancellationsByYou' => $requests->where('cancelled_by', 'provider')->where('late_cancellation', true)->count(),
                'noShows' => $byStatus[Booking::STATUS_NO_SHOW] ?? 0,
                'completedJobs' => $completed->count(),
                'earnings' => $earnings,
                'averageJobValue' => $completed->isNotEmpty() ? round($earnings / $completed->count(), 2) : 0,
                // Of the requests answered, how many were accepted; of the accepted jobs that are over, how many were completed.
                'acceptRate' => $answered ? round($acceptedIds->count() / $answered * 100) : null,
                'completionRate' => $acceptedDone->isNotEmpty()
                    ? round($acceptedDone->where('status', Booking::STATUS_COMPLETED)->count() / $acceptedDone->count() * 100)
                    : null,
                'customers' => $customers,
                'repeatCustomers' => $repeat,
            ],
            'monthly' => $this->monthly($provider),
            'services' => $completed->groupBy('provider_service_id')->map(function ($jobs) {
                $service = $jobs->first()->providerService->service;
                $rated = $jobs->pluck('review')->filter();

                return [
                    'name' => $service->name,
                    'category' => $service->category?->name,
                    'icon' => $service->category?->icon,
                    'jobs' => $jobs->count(),
                    'earnings' => round($jobs->sum(fn (Booking $b) => $b->servicePrice()), 2),
                    'averageRating' => $rated->isNotEmpty() ? round($rated->avg('rating'), 1) : null,
                ];
            })->sortByDesc('earnings')->values(),
            'ratings' => [
                'average' => (float) $provider->average_rating,
                'total' => $provider->total_reviews,
                'breakdown' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($stars) => [$stars => (int) ($breakdown[$stars] ?? 0)]),
            ],
        ]]);
    }

    /** Completed jobs dated from $since up to today. */
    private function completedSince(ProviderProfile $provider, CarbonImmutable $since)
    {
        return Booking::query()->forProvider($provider->id)
            ->where('status', Booking::STATUS_COMPLETED)
            ->whereDate('booking_date', '>=', $since->toDateString())
            ->get();
    }

    /** Completed jobs and earnings for each of the last six months (oldest first). */
    private function monthly(ProviderProfile $provider): array
    {
        $first = now(Booking::TIMEZONE)->startOfMonth()->subMonths(5);
        $jobs = Booking::query()->forProvider($provider->id)
            ->where('status', Booking::STATUS_COMPLETED)
            ->whereDate('booking_date', '>=', $first->toDateString())
            ->get()
            ->groupBy(fn (Booking $b) => $b->booking_date->format('Y-m'));

        $months = [];
        for ($m = $first->toImmutable(); $m->lessThanOrEqualTo(now(Booking::TIMEZONE)); $m = $m->addMonth()) {
            $key = $m->format('Y-m');
            $inMonth = $jobs->get($key, collect());
            $months[] = [
                'month' => $key,
                'label' => $m->format('M Y'),
                'jobs' => $inMonth->count(),
                'earnings' => round($inMonth->sum(fn (Booking $b) => $b->servicePrice()), 2),
            ];
        }

        return $months;
    }

    private function since(string $range): CarbonImmutable
    {
        return CarbonImmutable::now(Booking::TIMEZONE)->startOfDay()->subDays(self::RANGES[$range] - 1);
    }

    private function provider(Request $request): ProviderProfile
    {
        $provider = $request->user()->providerProfile;
        abort_unless($provider, 403, 'Provider profile not found.');

        return $provider;
    }
}
