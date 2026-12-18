<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\Booking;
use App\Models\ProviderDayOff;
use App\Models\ProviderProfile;
use App\Services\DaysOff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The provider's weekly working hours (one shift per day), whole days off (holidays, leave) and the
 * barangays they serve. Residents can only book times inside these hours, off those days, in these barangays.
 * Changing hours or areas doesn't touch bookings already made; adding days off declines the unanswered
 * requests on them (see App\Services\DaysOff).
 */
class ScheduleController extends Controller
{
    public const EARLIEST = '06:00';

    public const LATEST = '21:00';

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->data($this->provider($request))]);
    }

    public function update(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        $data = $request->validate([
            'hours' => ['present', 'array', 'max:7'],
            'hours.*.day' => ['required', 'integer', 'between:0,6', 'distinct'],
            'hours.*.start' => ['required', 'date_format:H:i', 'after_or_equal:'.self::EARLIEST],
            'hours.*.end' => ['required', 'date_format:H:i', 'before_or_equal:'.self::LATEST],
            'service_areas' => ['required', 'array', 'min:1', 'max:200'],
            'service_areas.*' => ['string', 'distinct', Rule::exists('barangays', 'name')],
        ], [
            'hours.*.day.distinct' => 'Each day can only have one set of hours.',
            'hours.*.start.after_or_equal' => 'Working hours can start at 6:00 AM at the earliest.',
            'hours.*.end.before_or_equal' => 'Working hours can end at 9:00 PM at the latest.',
            'service_areas.required' => 'Choose at least one barangay you serve.',
            'service_areas.min' => 'Choose at least one barangay you serve.',
            'service_areas.*.exists' => 'Please choose barangays from the list.',
        ]);

        foreach ($data['hours'] as $i => $shift) {
            if ($shift['end'] <= $shift['start']) {
                throw ValidationException::withMessages(["hours.{$i}.end" => 'The end time must be after the start time.']);
            }
        }

        DB::transaction(function () use ($provider, $data) {
            $provider->availability()->delete();
            foreach ($data['hours'] as $shift) {
                $provider->availability()->create([
                    'day_of_week' => $shift['day'],
                    'start_time' => $shift['start'].':00',
                    'end_time' => $shift['end'].':00',
                    'is_available' => true,
                ]);
            }
            $provider->serviceAreas()->sync(Barangay::query()->whereIn('name', $data['service_areas'])->pluck('id'));
        });

        return response()->json(['data' => $this->data($provider->refresh()), 'message' => 'Working hours and service areas saved.']);
    }

    /** Adds whole days off: one day, or a range of days (both included). */
    public function storeDayOff(Request $request, DaysOff $daysOff): JsonResponse
    {
        $provider = $this->provider($request);
        $today = now(Booking::TIMEZONE)->toDateString();
        $lastDay = now(Booking::TIMEZONE)->addYear()->toDateString();
        $data = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.$lastDay],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:'.$lastDay],
            'reason' => ['nullable', 'string', 'max:100'],
        ], [
            'start_date.required' => 'Choose the first day off.',
            'start_date.after_or_equal' => 'Days off must be today or later.',
            'start_date.before_or_equal' => 'Days off can be added up to a year ahead.',
            'end_date.after_or_equal' => 'The last day off must be on or after the first.',
            'end_date.before_or_equal' => 'Days off can be added up to a year ahead.',
        ]);

        $result = $daysOff->add($provider, $request->user(), $data['start_date'], $data['end_date'] ?? $data['start_date'],
            isset($data['reason']) ? (trim($data['reason']) ?: null) : null);

        $message = 'Day off added: '.$result['dayOff']->label().'. Residents can\'t book you then.';
        if ($result['declined'] > 0) {
            $message .= ' '.$result['declined'].' unanswered request'.($result['declined'] === 1 ? ' was' : 's were')
                .' declined, and the resident'.($result['declined'] === 1 ? ' was' : 's were').' told.';
        }
        if ($result['reschedulesDeclined'] > 0) {
            $message .= ' '.$result['reschedulesDeclined'].' request'.($result['reschedulesDeclined'] === 1 ? '' : 's')
                .' to move a job onto these dates '.($result['reschedulesDeclined'] === 1 ? 'was' : 'were').' declined.';
        }

        return response()->json(['data' => $this->data($provider->refresh()), 'message' => $message], 201);
    }

    public function destroyDayOff(Request $request, ProviderDayOff $dayOff): JsonResponse
    {
        $provider = $this->provider($request);
        abort_unless($dayOff->provider_id === $provider->id, 404);
        $label = $dayOff->label();
        $dayOff->delete();

        return response()->json(['data' => $this->data($provider->refresh()), 'message' => "Day off removed: {$label}. Residents can book you then again."]);
    }

    private function data(ProviderProfile $provider): array
    {
        return [
            'hours' => $provider->availability()->where('is_available', true)->orderBy('day_of_week')->orderBy('start_time')->get()
                ->map(fn ($slot) => [
                    'day' => $slot->day_of_week,
                    'start' => substr($slot->start_time, 0, 5),
                    'end' => substr($slot->end_time, 0, 5),
                ])->values(),
            'daysOff' => $provider->daysOff()->upcoming()->get()->map->toData(true)->values(),
            'serviceAreas' => $provider->serviceAreas()->orderBy('name')->pluck('name')->values(),
            'homeBarangay' => $provider->barangay?->name,
            'limits' => ['earliest' => self::EARLIEST, 'latest' => self::LATEST],
        ];
    }

    private function provider(Request $request): ProviderProfile
    {
        $provider = $request->user()->providerProfile;
        abort_unless($provider, 403, 'Provider profile not found.');

        return $provider;
    }
}
