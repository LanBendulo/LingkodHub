<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Services\PlatformStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Demand Analytics: what residents ask for, where and when, how much of it providers answer, and where demand outruns
 * supply. Compared with the same number of days just before.
 */
class DemandController extends Controller
{
    private const RANGES = ['30d' => 30, '90d' => 90, '12m' => 365];

    public function show(Request $request): JsonResponse
    {
        $range = $request->validate(['range' => ['nullable', Rule::in(array_keys(self::RANGES))]])['range'] ?? '30d';
        $stats = PlatformStats::lastDays(self::RANGES[$range]);
        $previous = $stats->previous();
        $barangays = $stats->barangays();
        $served = PlatformStats::providersServing();

        return response()->json(['data' => [
            'range' => $range,
            'from' => $stats->fromDate,
            'to' => $stats->toDate,
            'summary' => [
                ...$stats->summary(),
                'medianResponseMinutes' => $stats->medianResponseMinutes(),
            ],
            'previous' => [
                'from' => $previous->fromDate,
                'to' => $previous->toDate,
                'requests' => $previous->requested()->count(),
            ],
            'categories' => $stats->categories(),
            'services' => $stats->services(),
            'barangays' => $barangays,
            'coverage' => [
                'barangays' => $total = Barangay::count(),
                'served' => $served->count(),
                'unserved' => max(0, $total - $served->count()),
            ],
            'timing' => $stats->timing(),
            'monthly' => PlatformStats::monthly(12),
            'providers' => array_values(array_filter($stats->providers(8), fn ($p) => $p['completed'] + $p['requests'] > 0)),
        ]]);
    }
}
