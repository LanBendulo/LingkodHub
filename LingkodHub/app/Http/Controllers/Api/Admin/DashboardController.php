<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\BookingStatusHistory;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The admin home page, and the counts behind the admin sidebar badges.
 *
 * Demand ("requests") is counted by when residents asked (created_at, in Davao time); completed jobs and money by the
 * job date, as on the provider pages. Money is the amount residents paid for completed jobs; LingkodHub's part is the
 * platform fee on those jobs.
 */
class DashboardController extends Controller
{
    private const RANGES = ['7d' => 7, '30d' => 30, '90d' => 90];

    /** Things waiting on an admin (sidebar badges and the dashboard's "Needs attention" tiles). */
    public function attention(): JsonResponse
    {
        return response()->json(['data' => $this->attentionCounts()]);
    }

    public function show(Request $request): JsonResponse
    {
        $range = $request->validate(['range' => ['nullable', Rule::in(array_keys(self::RANGES))]])['range'] ?? '30d';
        $days = self::RANGES[$range];
        $today = CarbonImmutable::now(Booking::TIMEZONE)->startOfDay();
        $since = $today->subDays($days - 1);
        $sinceUtc = $since->utc();
        $sinceDate = $since->toDateString();

        $requested = fn () => Booking::query()->where('bookings.created_at', '>=', $sinceUtc);
        $done = fn () => Booking::query()->where('status', Booking::STATUS_COMPLETED)->whereDate('booking_date', '>=', $sinceDate);

        $requests = $requested()->count();
        $unanswered = $requested()->whereIn('status', [Booking::STATUS_DECLINED, Booking::STATUS_EXPIRED])->count();

        return response()->json(['data' => [
            'range' => $range,
            'since' => $sinceDate,
            'attention' => $this->attentionCounts(),
            'totals' => [
                'residents' => User::where('role', 'resident')->where('status', 'active')->count(),
                'providers' => ProviderProfile::query()->listed()->count(),
                'bookingsToday' => Booking::query()->whereDate('booking_date', $today->toDateString())
                    ->whereIn('status', [...Booking::ACTIVE_STATUSES, Booking::STATUS_COMPLETED])->count(),
                'activeBookings' => Booking::query()->whereIn('status', Booking::ACTIVE_STATUSES)->count(),
            ],
            'period' => [
                'requests' => $requests,
                'completed' => $done()->count(),
                'paidByResidents' => (float) $done()->sum('total_amount'),
                'platformFees' => (float) $done()->sum('platform_fee'),
                'cancelled' => $requested()->where('status', Booking::STATUS_CANCELLED)->count(),
                'unanswered' => $unanswered,
                'unansweredRate' => $requests > 0 ? (int) round($unanswered / $requests * 100) : null,
                'newResidents' => User::where('role', 'resident')->where('created_at', '>=', $sinceUtc)->count(),
                'newProviders' => User::where('role', 'provider')->where('created_at', '>=', $sinceUtc)->count(),
            ],
            'series' => $this->requestSeries($since, $today, $days),
            'services' => $this->topServices($sinceUtc),
            'barangays' => $this->topBarangays($sinceUtc),
            'activity' => $this->activity(),
        ]]);
    }

    private function attentionCounts(): array
    {
        return [
            'applications' => ProviderProfile::where('verification_status', 'pending')->count(),
            'payments' => Payment::query()->forVerification()->count(),
            'refunds' => Payment::query()->refundDue()->count(),
            'disputes' => BookingDispute::where('status', BookingDispute::OPEN)->count(),
        ];
    }

    /** Requests per day (7 and 30 days) or per week (90 days), oldest first, with no gaps. */
    private function requestSeries(CarbonImmutable $since, CarbonImmutable $today, int $days): array
    {
        $weekly = $days > 31;
        $buckets = [];
        for ($day = $since; $day <= $today; $day = $day->addDays($weekly ? 7 : 1)) {
            $buckets[$day->toDateString()] = [
                'start' => $day->toDateString(),
                'label' => $weekly ? 'Week of '.$day->format('M j') : $day->format('D, M j'),
                'short' => $day->format($weekly ? 'M j' : 'j'),
                'requests' => 0,
            ];
        }
        $starts = array_keys($buckets);

        Booking::query()->where('created_at', '>=', $since->utc())->pluck('created_at')
            ->each(function ($at) use (&$buckets, $starts, $since, $weekly) {
                $day = CarbonImmutable::parse($at)->setTimezone(Booking::TIMEZONE)->startOfDay();
                $index = intdiv((int) $since->diffInDays($day), $weekly ? 7 : 1);
                if (isset($starts[$index])) {
                    $buckets[$starts[$index]]['requests']++;
                }
            });

        return array_values($buckets);
    }

    /** Most requested services in the period, with how many of those requests ended completed. */
    private function topServices(CarbonImmutable $sinceUtc): array
    {
        return Booking::query()->toBase()
            ->join('provider_services', 'provider_services.id', '=', 'bookings.provider_service_id')
            ->join('services', 'services.id', '=', 'provider_services.service_id')
            ->join('service_categories', 'service_categories.id', '=', 'services.category_id')
            ->where('bookings.created_at', '>=', $sinceUtc)
            ->groupBy('services.id', 'services.name', 'service_categories.name', 'service_categories.icon')
            ->selectRaw('services.id, services.name, service_categories.name as category, service_categories.icon,
                count(*) as requests, sum(case when bookings.status = ? then 1 else 0 end) as completed', [Booking::STATUS_COMPLETED])
            ->orderByDesc('requests')->orderBy('services.name')->limit(6)->get()
            ->map(fn ($row) => [
                'id' => $row->id, 'name' => $row->name, 'category' => $row->category, 'icon' => $row->icon,
                'requests' => (int) $row->requests, 'completed' => (int) $row->completed,
            ])->all();
    }

    /**
     * Barangays with the most requests in the period, with requests nobody took (declined or expired) and how many
     * listed providers serve each one: where demand outruns supply.
     */
    private function topBarangays(CarbonImmutable $sinceUtc): array
    {
        $rows = Booking::query()->toBase()
            ->join('barangays', 'barangays.id', '=', 'bookings.barangay_id')
            ->where('bookings.created_at', '>=', $sinceUtc)
            ->groupBy('barangays.id', 'barangays.name', 'barangays.district')
            ->selectRaw('barangays.id, barangays.name, barangays.district, count(*) as requests,
                sum(case when bookings.status in (?, ?) then 1 else 0 end) as unanswered', [Booking::STATUS_DECLINED, Booking::STATUS_EXPIRED])
            ->orderByDesc('requests')->orderBy('barangays.name')->limit(6)->get();

        // A provider with no areas set serves their own barangay.
        $served = ProviderProfile::query()->listed()->with('serviceAreas:id')->get(['id', 'barangay_id'])
            ->flatMap(fn (ProviderProfile $p) => $p->serviceAreas->isEmpty() ? [$p->barangay_id] : $p->serviceAreas->pluck('id')->all())
            ->countBy();

        return $rows->map(fn ($row) => [
            'id' => $row->id, 'name' => $row->name, 'district' => $row->district,
            'requests' => (int) $row->requests, 'unanswered' => (int) $row->unanswered,
            'providers' => (int) ($served[$row->id] ?? 0),
        ])->all();
    }

    /** Latest booking steps and admin actions, newest first. */
    private function activity(): array
    {
        $steps = BookingStatusHistory::query()
            ->with(['booking.providerService.service', 'booking.barangay', 'changedBy:id,role'])
            ->latest('created_at')->latest('id')->limit(8)->get()
            ->map(fn (BookingStatusHistory $h) => [
                'type' => 'booking',
                'at' => $h->created_at?->toIso8601String(),
                'status' => $h->status,
                'by' => $h->changedBy?->role ?? 'system',
                'bookingId' => $h->booking_id,
                'reference' => $h->booking?->reference(),
                'title' => $h->booking?->providerService?->service?->name,
                'detail' => $h->booking?->barangay?->name,
            ]);

        $admin = ActivityLog::query()->with('user:id,first_name,last_name')->latest('created_at')->latest('id')->limit(5)->get()
            ->map(fn (ActivityLog $log) => [
                'type' => 'admin',
                'at' => $log->created_at?->toIso8601String(),
                'action' => $log->action,
                'by' => $log->user ? trim("{$log->user->first_name} {$log->user->last_name}") : 'System',
                'title' => $log->description,
            ]);

        return $steps->concat($admin)->sortByDesc('at')->take(10)->values()->all();
    }
}
