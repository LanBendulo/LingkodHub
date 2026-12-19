<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ProviderService;
use App\Models\Service;
use App\Services\JobTimes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Real job times against the catalogue estimates (all completed jobs so far, see JobTimes), and changing an estimate.
 *
 * A service is flagged once it has JobTimes::MIN_JOBS timed jobs: 'slower' when the typical real time is longer than
 * the time bookings block (the longer end of the estimate, so jobs run into the next booking), 'faster' when it is
 * half that or less (providers lose free time).
 */
class JobTimesController extends Controller
{
    public function index(): JsonResponse
    {
        $real = JobTimes::typical('provider_services.service_id');
        $ownTimes = ProviderService::query()->whereNotNull('duration_minutes')
            ->selectRaw('service_id, count(*) as total')->groupBy('service_id')->pluck('total', 'service_id');

        $rows = Service::query()->with('category')->whereIn('id', $real->keys())->get()
            ->map(function (Service $service) use ($real, $ownTimes) {
                $r = $real[$service->id];
                $base = (int) $service->duration_minutes;
                $flag = $r['jobs'] < JobTimes::MIN_JOBS ? null
                    : ($r['typical'] > $base ? 'slower' : ($r['typical'] <= $base / 2 ? 'faster' : 'ok'));

                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'category' => $service->category?->name,
                    'priceUnit' => $service->isPerUnit() ? $service->price_unit : null,
                    'estimate' => $service->estimated_duration,
                    'blockMinutes' => $base,
                    'jobs' => $r['jobs'],
                    'providers' => $r['providers'],
                    'typicalMinutes' => $r['typical'],
                    'typicalLabel' => JobTimes::label(max(1, $r['typical'])),
                    'ownTimes' => (int) ($ownTimes[$service->id] ?? 0),
                    'flag' => $flag,
                ];
            })
            ->sortBy([
                fn ($a, $b) => (int) in_array($b['flag'], ['slower', 'faster'], true) <=> (int) in_array($a['flag'], ['slower', 'faster'], true),
                fn ($a, $b) => $b['jobs'] <=> $a['jobs'],
                fn ($a, $b) => strcmp($a['name'], $b['name']),
            ])->values();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'minJobs' => JobTimes::MIN_JOBS,
                'timedJobs' => $real->sum('jobs'),
                'steps' => collect(JobTimes::STEPS)->map(fn ($m) => ['minutes' => $m, 'label' => JobTimes::label($m)])->values(),
            ],
        ]);
    }

    /** A new catalogue estimate: bookings block its longer end. Jobs already booked keep their time. */
    public function update(Request $request, Service $service): JsonResponse
    {
        $data = $request->validate([
            'duration_from' => ['required', 'integer', Rule::in(JobTimes::STEPS)],
            'duration_to' => ['required', 'integer', Rule::in(JobTimes::STEPS)],
        ], [
            'duration_from.in' => 'Choose a time from the list.',
            'duration_to.in' => 'Choose a time from the list.',
        ]);
        if ($data['duration_from'] > $data['duration_to']) {
            throw ValidationException::withMessages(['duration_to' => 'The longest time must be at least the shortest time.']);
        }

        $old = $service->estimated_duration;
        $service->update([
            'estimated_duration' => Service::durationLabel($data['duration_from'], $data['duration_to']),
            'duration_minutes' => $data['duration_to'],
        ]);
        ActivityLog::record($request, 'service.estimate-changed',
            "Estimate for \"{$service->name}\" changed from {$old} to {$service->estimated_duration}.");

        return response()->json([
            'message' => "{$service->name} now usually takes {$service->estimated_duration}. New bookings block "
                .JobTimes::label($service->duration_minutes).'; jobs already booked keep their time.',
        ]);
    }
}
