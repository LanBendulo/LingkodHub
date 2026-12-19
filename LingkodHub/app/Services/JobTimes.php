<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\PriceAdjustment;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How long jobs really take, and the provider's own usual time per service.
 *
 * A job's real time runs from Start to Mark as done (bookings.actual_minutes). Times are compared per unit for
 * per-unit services (3 aircons taking 3 hours = 1 hour each). Only completed jobs count, and not:
 * - times under MIN_MINUTES or over MAX_MINUTES (Start and Mark as done tapped together, or done forgotten);
 * - quote-based visits that ended as inspection only (no repair was done).
 *
 * A provider's usual time is one of STEPS, between about half and double the catalogue time.
 */
class JobTimes
{
    public const STEPS = [15, 20, 30, 45, 60, 90, 120, 150, 180, 240, 300, 360, 420, 480, 600, 720];

    /** Finished jobs of a service needed before suggesting a usual time (and before admins see a flag). */
    public const MIN_JOBS = 5;

    public const MIN_MINUTES = 5;

    public const MAX_MINUTES = 720;

    /**
     * The usual times a provider may choose for a service that takes $base minutes in the catalogue: the steps from
     * about half (the step at or just below half) to about double (the step at or just above double).
     *
     * @return list<int>
     */
    public static function options(int $base): array
    {
        $low = collect(self::STEPS)->filter(fn ($s) => $s <= $base / 2)->last() ?? self::STEPS[0];
        $high = collect(self::STEPS)->first(fn ($s) => $s >= $base * 2) ?? self::STEPS[array_key_last(self::STEPS)];

        return collect(self::STEPS)->push($base)->unique()->sort()
            ->filter(fn ($s) => $s >= $low && $s <= $high)->values()->all();
    }

    /** $minutes moved inside the options for $base (for a usual time set before the catalogue time changed). */
    public static function clamp(int $base, int $minutes): int
    {
        $options = self::options($base);

        return max($options[0], min($options[array_key_last($options)], $minutes));
    }

    /** "45 mins", "1 hour", "1.5 hours", "1 hr 10 mins". */
    public static function label(int $minutes): string
    {
        if ($minutes === 1) {
            return '1 min';
        }
        if ($minutes >= 60 && $minutes % 30 !== 0) {
            return intdiv($minutes, 60).' hr '.($minutes % 60).' mins';
        }

        return Service::durationLabel($minutes, $minutes);
    }

    /** The usual time to suggest from a typical real time: the next option up, so the provider isn't booked too tightly. */
    public static function suggest(int $base, float $typical): int
    {
        $options = self::options($base);

        return collect($options)->first(fn ($s) => $s >= $typical - 0.5) ?? $options[array_key_last($options)];
    }

    /**
     * Typical real time per unit (the median) and how many jobs it is based on, for each key of $groupBy
     * ('provider_services.id' or 'provider_services.service_id'), optionally only for some keys.
     *
     * @return Collection<int, array{jobs: int, typical: int, providers: int}>
     */
    public static function typical(string $groupBy, ?array $keys = null): Collection
    {
        return self::timed()
            ->when($keys !== null, fn ($q) => $q->whereIn($groupBy, $keys))
            ->get([
                "{$groupBy} as group_key", 'provider_services.provider_id', 'bookings.actual_minutes', 'bookings.quantity', 'bookings.price_unit',
            ])
            ->groupBy('group_key')
            ->map(function (Collection $jobs) {
                $perUnit = $jobs->map(fn ($b) => $b->actual_minutes / ($b->price_unit ? max(1, (int) $b->quantity) : 1));

                return [
                    'jobs' => $jobs->count(),
                    'typical' => (int) round(self::median($perUnit->all())),
                    'providers' => $jobs->pluck('provider_id')->unique()->count(),
                ];
            });
    }

    /** Completed jobs with a real time that counts. */
    public static function timed(): Builder
    {
        return Booking::query()
            ->join('provider_services', 'provider_services.id', '=', 'bookings.provider_service_id')
            ->where('bookings.status', Booking::STATUS_COMPLETED)
            ->whereBetween('bookings.actual_minutes', [self::MIN_MINUTES, self::MAX_MINUTES])
            ->where(fn ($q) => $q->where('bookings.quote_based', false)
                ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('price_adjustments')
                    ->whereColumn('price_adjustments.booking_id', 'bookings.id')
                    ->where('price_adjustments.kind', PriceAdjustment::KIND_QUOTE)
                    ->where('price_adjustments.status', PriceAdjustment::APPROVED)));
    }

    /** @param list<float|int> $values */
    public static function median(array $values): float
    {
        sort($values);
        $count = count($values);
        if ($count === 0) {
            return 0;
        }
        $middle = intdiv($count, 2);

        return $count % 2 ? (float) $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }
}
