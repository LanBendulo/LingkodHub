<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\BookingStatusHistory;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderRequest;
use App\Models\User;
use App\Services\PlatformStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The admin home page, and the counts behind the admin sidebar badges.
 *
 * Figures come from PlatformStats: demand ("requests") by when residents asked, completed jobs and money by the job
 * date. Money is the amount residents paid for completed jobs; LingkodHub's part is the platform fee on those jobs.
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
        $stats = PlatformStats::lastDays($days);
        $today = CarbonImmutable::now(Booking::TIMEZONE)->startOfDay();
        $summary = $stats->summary();

        return response()->json(['data' => [
            'range' => $range,
            'since' => $stats->fromDate,
            'attention' => $this->attentionCounts(),
            'totals' => [
                'residents' => User::where('role', '!=', 'admin')->whereHas('residentProfile')->where('status', 'active')->count(),
                'providers' => ProviderProfile::query()->listed()->count(),
                'bookingsToday' => Booking::query()->whereDate('booking_date', $today->toDateString())
                    ->whereIn('status', [...Booking::ACTIVE_STATUSES, Booking::STATUS_COMPLETED])->count(),
                'activeBookings' => Booking::query()->whereIn('status', Booking::ACTIVE_STATUSES)->count(),
            ],
            'period' => collect($summary)->only([
                'requests', 'completed', 'paidByResidents', 'platformFees', 'cancelled', 'unanswered', 'unansweredRate',
                'newResidents', 'newProviders',
            ])->all(),
            'series' => $this->requestSeries($stats->from, $today, $days),
            'services' => $stats->services(6),
            'barangays' => $stats->barangays(6),
            'activity' => $this->activity(),
        ]]);
    }

    private function attentionCounts(): array
    {
        return [
            'applications' => ProviderProfile::where('verification_status', 'pending')->count(),
            'payments' => Payment::query()->forVerification()->count(),
            'refunds' => PaymentController::refundsDueCount(),
            'disputes' => BookingDispute::where('status', BookingDispute::OPEN)->count(),
            'requests' => ProviderRequest::where('status', ProviderRequest::PENDING)->count(),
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
