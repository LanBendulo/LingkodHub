<?php

namespace App\Services;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ProviderSettlement;
use App\Models\Refund;
use App\Models\ResidentProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Platform figures for a period of whole days in Davao time, used by the admin dashboard, Demand Analytics and
 * Reports.
 *
 * Two ways of counting, as on the provider pages:
 *  - demand ("requests") by when residents asked (created_at), with what became of those requests;
 *  - completed jobs and money by the job date (booking_date). Payments by the day they were paid or refunded.
 */
class PlatformStats
{
    public readonly CarbonImmutable $fromUtc;

    /** Start of the day after the period (exclusive). */
    public readonly CarbonImmutable $untilUtc;

    public readonly string $fromDate;

    public readonly string $toDate;

    /** @param CarbonImmutable $from,$to first and last day (any time on them), in any timezone */
    public function __construct(public readonly CarbonImmutable $from, public readonly CarbonImmutable $to)
    {
        $first = $from->setTimezone(Booking::TIMEZONE)->startOfDay();
        $last = $to->setTimezone(Booking::TIMEZONE)->startOfDay();
        $this->fromDate = $first->toDateString();
        $this->toDate = $last->toDateString();
        $this->fromUtc = $first->utc();
        $this->untilUtc = $last->addDay()->utc();
    }

    /** The last $days days, today included. */
    public static function lastDays(int $days): self
    {
        $today = CarbonImmutable::now(Booking::TIMEZONE)->startOfDay();

        return new self($today->subDays($days - 1), $today);
    }

    public static function between(string $from, string $to): self
    {
        return new self(CarbonImmutable::parse($from, Booking::TIMEZONE), CarbonImmutable::parse($to, Booking::TIMEZONE));
    }

    public function days(): int
    {
        return (int) CarbonImmutable::parse($this->fromDate)->diffInDays(CarbonImmutable::parse($this->toDate)) + 1;
    }

    /** The same number of days just before this period. */
    public function previous(): self
    {
        $first = CarbonImmutable::parse($this->fromDate, Booking::TIMEZONE);

        return new self($first->subDays($this->days()), $first->subDay());
    }

    /** Requests residents made in the period. */
    public function requested(): Builder
    {
        return Booking::query()->where('bookings.created_at', '>=', $this->fromUtc)->where('bookings.created_at', '<', $this->untilUtc);
    }

    /** Jobs completed with a job date in the period. */
    public function jobsDone(): Builder
    {
        return Booking::query()->where('bookings.status', Booking::STATUS_COMPLETED)
            ->whereDate('bookings.booking_date', '>=', $this->fromDate)->whereDate('bookings.booking_date', '<=', $this->toDate);
    }

    private function createdIn(Builder $query, string $column = 'created_at'): Builder
    {
        return $query->where($column, '>=', $this->fromUtc)->where($column, '<', $this->untilUtc);
    }

    public function summary(): array
    {
        $requests = $this->requested()->count();
        $unanswered = $this->requested()->whereIn('status', [Booking::STATUS_DECLINED, Booking::STATUS_EXPIRED])->count();
        $completedRequests = $this->requested()->where('status', Booking::STATUS_COMPLETED)->count();
        $reviews = $this->createdIn(Review::query());

        return [
            'requests' => $requests,
            'unanswered' => $unanswered,
            'unansweredRate' => self::rate($unanswered, $requests),
            'cancelled' => $this->requested()->where('status', Booking::STATUS_CANCELLED)->count(),
            'lateCancellations' => $this->requested()->where('late_cancellation', true)->count(),
            // Of the requests made in the period, how many ended as completed jobs.
            'completedRequests' => $completedRequests,
            'completionRate' => self::rate($completedRequests, $requests),
            'completed' => $this->jobsDone()->count(),
            'paidByResidents' => round((float) $this->jobsDone()->sum('total_amount'), 2),
            'platformFees' => round((float) $this->jobsDone()->sum('platform_fee'), 2),
            // By side: someone who signs up as a resident and later adds a business counts as both.
            'newResidents' => $this->createdIn(ResidentProfile::query())->count(),
            'newProviders' => $this->createdIn(ProviderProfile::query())->count(),
            'reviews' => (clone $reviews)->count(),
            'averageRating' => ($avg = (clone $reviews)->avg('rating')) !== null ? round((float) $avg, 1) : null,
        ];
    }

    /** Requests made in the period by what became of them. @return array<string, int> */
    public function statuses(): array
    {
        return $this->requested()->toBase()->groupBy('status')->selectRaw('status, count(*) as n')
            ->pluck('n', 'status')->map(fn ($n) => (int) $n)->sortDesc()->all();
    }

    /**
     * Requests per service, with what became of them and how many listed providers offer it.
     * $all also lists active services nobody asked for.
     */
    public function services(?int $limit = null, bool $all = false): array
    {
        $stats = $this->requested()->toBase()
            ->join('provider_services', 'provider_services.id', '=', 'bookings.provider_service_id')
            ->groupBy('provider_services.service_id')
            ->selectRaw('provider_services.service_id as id, count(*) as requests,
                sum(case when bookings.status = ? then 1 else 0 end) as completed,
                sum(case when bookings.status in (?, ?) then 1 else 0 end) as unanswered,
                sum(case when bookings.status = ? then 1 else 0 end) as cancelled',
                [Booking::STATUS_COMPLETED, Booking::STATUS_DECLINED, Booking::STATUS_EXPIRED, Booking::STATUS_CANCELLED])
            ->get()->keyBy('id');

        $offering = ProviderService::query()->where('is_available', true)
            ->whereHas('provider', fn ($q) => $q->listed())
            ->toBase()->groupBy('service_id')->selectRaw('service_id, count(*) as n')->pluck('n', 'service_id');

        $services = Service::query()->with('category:id,name,icon')
            ->when(! $all, fn ($q) => $q->whereIn('id', $stats->keys()))
            ->when($all, fn ($q) => $q->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $stats->keys())))
            ->get(['id', 'name', 'category_id']);

        $rows = $services->map(function (Service $service) use ($stats, $offering) {
            $s = $stats[$service->id] ?? null;
            $requests = (int) ($s->requests ?? 0);

            return [
                'id' => $service->id,
                'name' => $service->name,
                'category' => $service->category?->name,
                'icon' => $service->category?->icon,
                'requests' => $requests,
                'completed' => (int) ($s->completed ?? 0),
                'unanswered' => (int) ($s->unanswered ?? 0),
                'unansweredRate' => self::rate((int) ($s->unanswered ?? 0), $requests),
                'cancelled' => (int) ($s->cancelled ?? 0),
                'providers' => (int) ($offering[$service->id] ?? 0),
            ];
        });

        return self::top($rows, $limit);
    }

    /** Share of requests per service category. */
    public function categories(): array
    {
        $rows = collect($this->services())->groupBy('category')->map(fn (Collection $group, $name) => [
            'name' => $name ?: 'Other',
            'icon' => $group->first()['icon'],
            'requests' => $group->sum('requests'),
            'completed' => $group->sum('completed'),
        ])->values();
        $total = $rows->sum('requests');

        return $rows->map(fn ($row) => [...$row, 'share' => self::rate($row['requests'], $total)])
            ->sortBy([['requests', 'desc'], ['name', 'asc']])->values()->all();
    }

    /**
     * Requests per barangay with requests nobody took (declined or expired) and how many listed providers serve it:
     * where demand outruns supply. $all also lists barangays with no requests.
     */
    public function barangays(?int $limit = null, bool $all = false): array
    {
        $stats = $this->requested()->toBase()->groupBy('barangay_id')
            ->selectRaw('barangay_id as id, count(*) as requests,
                sum(case when status = ? then 1 else 0 end) as completed,
                sum(case when status in (?, ?) then 1 else 0 end) as unanswered',
                [Booking::STATUS_COMPLETED, Booking::STATUS_DECLINED, Booking::STATUS_EXPIRED])
            ->get()->keyBy('id');
        $served = self::providersServing();

        $rows = Barangay::query()->when(! $all, fn ($q) => $q->whereIn('id', $stats->keys()))
            ->get(['id', 'name', 'district'])
            ->map(function (Barangay $b) use ($stats, $served) {
                $s = $stats[$b->id] ?? null;
                $requests = (int) ($s->requests ?? 0);

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'district' => $b->district,
                    'requests' => $requests,
                    'completed' => (int) ($s->completed ?? 0),
                    'unanswered' => (int) ($s->unanswered ?? 0),
                    'unansweredRate' => self::rate((int) ($s->unanswered ?? 0), $requests),
                    'providers' => (int) ($served[$b->id] ?? 0),
                ];
            });

        return self::top($rows, $limit);
    }

    /** Listed providers serving each barangay (a provider with no areas set serves their own barangay). */
    public static function providersServing(): Collection
    {
        return ProviderProfile::query()->listed()->with('serviceAreas:id')->get(['id', 'barangay_id'])
            ->flatMap(fn (ProviderProfile $p) => $p->serviceAreas->isEmpty() ? [$p->barangay_id] : $p->serviceAreas->pluck('id')->all())
            ->filter()->countBy();
    }

    /**
     * Per provider: requests received in the period and what became of them, plus jobs completed and earnings by job
     * date. Approved providers, and any other provider who had a booking in the period. Sorted by completed jobs.
     */
    public function providers(?int $limit = null): array
    {
        $requests = $this->requested()->toBase()
            ->join('provider_services', 'provider_services.id', '=', 'bookings.provider_service_id')
            ->groupBy('provider_services.provider_id')
            ->selectRaw('provider_services.provider_id as id, count(*) as requests,
                sum(case when bookings.status in (?, ?) then 1 else 0 end) as unanswered,
                sum(case when bookings.status = ? and bookings.cancelled_by = ? then 1 else 0 end) as cancelled_by_provider,
                sum(case when bookings.late_cancellation = ? and bookings.cancelled_by = ? then 1 else 0 end) as late_by_provider,
                sum(case when bookings.status = ? then 1 else 0 end) as no_shows',
                [Booking::STATUS_DECLINED, Booking::STATUS_EXPIRED, Booking::STATUS_CANCELLED, 'provider', true, 'provider', Booking::STATUS_NO_SHOW])
            ->get()->keyBy('id');

        $done = $this->jobsDone()->toBase()
            ->join('provider_services', 'provider_services.id', '=', 'bookings.provider_service_id')
            ->groupBy('provider_services.provider_id')
            ->selectRaw('provider_services.provider_id as id, count(*) as completed, sum(bookings.total_amount - bookings.platform_fee) as earnings')
            ->get()->keyBy('id');

        $ids = $requests->keys()->merge($done->keys())->unique();
        $rows = ProviderProfile::query()
            ->with(['user:id,first_name,last_name,email,status,deleted_at', 'barangay:id,name'])
            ->where(fn ($q) => $q->where('verification_status', 'approved')->orWhereIn('id', $ids))
            ->get()
            ->map(function (ProviderProfile $p) use ($requests, $done) {
                $r = $requests[$p->id] ?? null;
                $d = $done[$p->id] ?? null;
                $user = $p->user;

                return [
                    'id' => $p->id,
                    'businessName' => $p->business_name,
                    'owner' => $user ? trim("{$user->first_name} {$user->last_name}") : null,
                    'email' => $user?->email,
                    'barangay' => $p->barangay?->name,
                    'account' => ! $user ? 'deleted' : ($user->trashed() ? 'archived' : $user->status),
                    'verification' => $p->verification_status,
                    'requests' => (int) ($r->requests ?? 0),
                    'unanswered' => (int) ($r->unanswered ?? 0),
                    'cancelledByProvider' => (int) ($r->cancelled_by_provider ?? 0),
                    'lateCancellations' => (int) ($r->late_by_provider ?? 0),
                    'noShows' => (int) ($r->no_shows ?? 0),
                    'completed' => (int) ($d->completed ?? 0),
                    'earnings' => round((float) ($d->earnings ?? 0), 2),
                    'rating' => $p->total_reviews > 0 ? round((float) $p->average_rating, 1) : null,
                    'reviews' => (int) $p->total_reviews,
                ];
            })
            ->sortBy([['completed', 'desc'], ['requests', 'desc'], ['businessName', 'asc']])->values();

        return $limit ? $rows->take($limit)->all() : $rows->all();
    }

    /**
     * Money moving through LingkodHub in the period: payments received (by the day paid), refunds sent, provider
     * payouts and fee remittances; plus what is waiting right now.
     */
    public function money(): array
    {
        $received = $this->createdIn(Payment::query()->whereIn('status', [Payment::PAID, Payment::REFUNDED]), 'paid_at')
            ->toBase()->groupBy('payment_method')->selectRaw('payment_method, count(*) as n, sum(amount) as total')
            ->get()->keyBy('payment_method');
        $refunded = $this->createdIn(Payment::query()->where('status', Payment::REFUNDED), 'refunded_at');
        $partRefunded = $this->createdIn(Refund::query(), 'refunded_at');
        $partDue = Refund::query()->due();
        $settlements = $this->createdIn(ProviderSettlement::query())->toBase()->groupBy('direction')
            ->selectRaw('direction, count(*) as n, sum(amount) as total')->get()->keyBy('direction');
        $refundDue = Payment::query()->refundDue();
        $toVerify = Payment::query()->forVerification();

        return [
            'received' => collect(Payment::METHODS)->map(fn (string $m) => [
                'method' => $m,
                'label' => Payment::METHOD_LABELS[$m],
                'count' => (int) ($received[$m]->n ?? 0),
                'amount' => round((float) ($received[$m]->total ?? 0), 2),
            ])->all(),
            'receivedTotal' => round((float) $received->sum('total'), 2),
            // Whole payments of cancelled bookings and partial refunds on jobs that still counted as done.
            'refunds' => [
                'count' => (clone $refunded)->count() + (clone $partRefunded)->count(),
                'amount' => round((float) (clone $refunded)->sum('amount') + (float) (clone $partRefunded)->sum('amount'), 2),
            ],
            'payouts' => [
                'count' => (int) ($settlements[ProviderSettlement::PAYOUT]->n ?? 0),
                'amount' => round((float) ($settlements[ProviderSettlement::PAYOUT]->total ?? 0), 2),
            ],
            'remittances' => [
                'count' => (int) ($settlements[ProviderSettlement::REMITTANCE]->n ?? 0),
                'amount' => round((float) ($settlements[ProviderSettlement::REMITTANCE]->total ?? 0), 2),
            ],
            'now' => [
                'refundDue' => [
                    'count' => (clone $refundDue)->count() + (clone $partDue)->count(),
                    'amount' => round((float) (clone $refundDue)->sum('amount') + (float) (clone $partDue)->sum('amount'), 2),
                ],
                'toVerify' => ['count' => (clone $toVerify)->count(), 'amount' => round((float) (clone $toVerify)->sum('amount'), 2)],
            ],
        ];
    }

    /** Median minutes from a request to the provider's first answer (accepted or declined), for requests in the period. */
    public function medianResponseMinutes(): ?int
    {
        $asked = $this->requested()->pluck('created_at', 'id');
        if ($asked->isEmpty()) {
            return null;
        }

        $minutes = BookingStatusHistory::query()
            ->whereIn('booking_id', $asked->keys())
            ->whereIn('status', [Booking::STATUS_CONFIRMED, Booking::STATUS_DECLINED])
            ->whereNotNull('changed_by')
            ->toBase()->groupBy('booking_id')->selectRaw('booking_id, min(created_at) as answered_at')->get()
            ->map(fn ($row) => max(0, (int) round(
                CarbonImmutable::parse($asked[$row->booking_id])->diffInSeconds(CarbonImmutable::parse($row->answered_at, 'UTC')) / 60)))
            ->sort()->values();

        if ($minutes->isEmpty()) {
            return null;
        }
        $middle = intdiv($minutes->count(), 2);

        return $minutes->count() % 2 ? $minutes[$middle] : (int) round(($minutes[$middle - 1] + $minutes[$middle]) / 2);
    }

    /** When residents want the work done: requests by day of the week and by hour of the job time. */
    public function timing(): array
    {
        $weekdays = array_fill(1, 7, 0);
        $hours = [];
        $this->requested()->get(['booking_date', 'booking_time'])->each(function (Booking $b) use (&$weekdays, &$hours) {
            $weekdays[(int) $b->booking_date->format('N')]++;
            $hour = (int) substr((string) $b->booking_time, 0, 2);
            $hours[$hour] = ($hours[$hour] ?? 0) + 1;
        });

        $first = $hours ? min(6, min(array_keys($hours))) : 6;
        $last = $hours ? max(20, max(array_keys($hours))) : 20;
        $names = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

        return [
            'weekdays' => collect($weekdays)->map(fn (int $n, int $d) => ['day' => $d, 'name' => $names[$d], 'short' => substr($names[$d], 0, 3), 'requests' => $n])->values()->all(),
            'hours' => collect(range($first, $last))->map(fn (int $h) => [
                'hour' => $h,
                'label' => CarbonImmutable::createFromTime($h)->format('g A'),
                'requests' => $hours[$h] ?? 0,
            ])->all(),
        ];
    }

    /** The last $months calendar months (this one included), oldest first. */
    public static function monthly(int $months = 12): array
    {
        $thisMonth = CarbonImmutable::now(Booking::TIMEZONE)->startOfMonth();
        $start = $thisMonth->subMonths($months - 1);
        $rows = [];
        for ($m = $start; $m <= $thisMonth; $m = $m->addMonth()) {
            $rows[$m->format('Y-m')] = [
                'month' => $m->format('Y-m'), 'label' => $m->format('F Y'), 'short' => $m->format('M'),
                'requests' => 0, 'unanswered' => 0, 'cancelled' => 0, 'completed' => 0, 'paidByResidents' => 0.0, 'platformFees' => 0.0,
            ];
        }

        Booking::query()->where('created_at', '>=', $start->utc())->get(['created_at', 'status'])
            ->each(function (Booking $b) use (&$rows) {
                $key = $b->created_at->copy()->setTimezone(Booking::TIMEZONE)->format('Y-m');
                if (! isset($rows[$key])) {
                    return;
                }
                $rows[$key]['requests']++;
                $rows[$key]['unanswered'] += in_array($b->status, [Booking::STATUS_DECLINED, Booking::STATUS_EXPIRED], true) ? 1 : 0;
                $rows[$key]['cancelled'] += $b->status === Booking::STATUS_CANCELLED ? 1 : 0;
            });

        Booking::query()->where('status', Booking::STATUS_COMPLETED)->whereDate('booking_date', '>=', $start->toDateString())
            ->get(['booking_date', 'total_amount', 'platform_fee'])
            ->each(function (Booking $b) use (&$rows) {
                $key = $b->booking_date->format('Y-m');
                if (! isset($rows[$key])) {
                    return;
                }
                $rows[$key]['completed']++;
                $rows[$key]['paidByResidents'] = round($rows[$key]['paidByResidents'] + (float) $b->total_amount, 2);
                $rows[$key]['platformFees'] = round($rows[$key]['platformFees'] + (float) $b->platform_fee, 2);
            });

        return array_values($rows);
    }

    /** Whole-number percentage, or null when there is nothing to divide by. */
    public static function rate(int $part, int $whole): ?int
    {
        return $whole > 0 ? (int) round($part / $whole * 100) : null;
    }

    private static function top(Collection $rows, ?int $limit): array
    {
        $sorted = $rows->sortBy([['requests', 'desc'], ['name', 'asc']])->values();

        return $limit ? $sorted->take($limit)->all() : $sorted->all();
    }
}
