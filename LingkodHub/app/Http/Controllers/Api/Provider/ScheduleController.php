<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\ProviderProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The provider's weekly working hours (one shift per day) and the barangays they serve.
 * Residents can only book times inside these hours, in these barangays.
 * Changing them doesn't touch bookings already made.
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

    private function data(ProviderProfile $provider): array
    {
        return [
            'hours' => $provider->availability()->where('is_available', true)->orderBy('day_of_week')->orderBy('start_time')->get()
                ->map(fn ($slot) => [
                    'day' => $slot->day_of_week,
                    'start' => substr($slot->start_time, 0, 5),
                    'end' => substr($slot->end_time, 0, 5),
                ])->values(),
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
