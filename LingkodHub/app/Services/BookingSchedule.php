<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ProviderDayOff;
use App\Models\ProviderProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * When and where a provider can be booked: their weekly working hours, the jobs they have
 * already accepted, and the barangays they cover. Used for new bookings, rescheduling and
 * the time slots shown on the booking form, so all three agree.
 *
 * A job keeps the provider busy for its duration (bookings.duration_minutes: the longer end of the
 * service's estimate, times the units for per-unit services), plus GAP_MINUTES to travel to the next
 * one. It must also finish within the provider's working hours.
 *
 * A provider without working hours can be booked from 6:00 AM (last start 8:00 PM), finishing by 9:00 PM, any day.
 */
class BookingSchedule
{
    public const MAX_DAYS_AHEAD = 90;

    public const DEFAULT_FIRST = '06:00';

    public const DEFAULT_LAST = '20:00';

    /** Without working hours, a job must be finished by then. */
    public const DEFAULT_FINISH = '21:00';

    /** Travel and clean-up time kept free after every job. */
    public const GAP_MINUTES = 30;

    /** Slots are offered on the hour (or every hour from the start of a shift). */
    public const SLOT_MINUTES = 60;

    /** The provider's working windows on $date: [['start' => '08:00', 'end' => '17:00'], ...], or null if they have not set hours. */
    public function windows(ProviderProfile $provider, string $date): ?Collection
    {
        $hours = $provider->availability()->where('is_available', true)->orderBy('start_time')->get();
        if ($hours->isEmpty()) {
            return null;
        }
        $day = CarbonImmutable::parse($date, Booking::TIMEZONE)->dayOfWeek;

        return $hours->where('day_of_week', $day)->map(fn ($slot) => [
            'start' => substr($slot->start_time, 0, 5),
            'end' => substr($slot->end_time, 0, 5),
        ])->values();
    }

    /**
     * Every start time residents can pick on $date for a job of $minutes, each marked available or why not:
     * 'past', 'booked' (overlaps an accepted job, counting travel time) or 'too-long' (would end after
     * working hours). $ignoreBookingId leaves that booking's own time free (for rescheduling it).
     *
     * @return array{date: string, hasHours: bool, dayOff: bool, minutes: int, gapMinutes: int, slots: array<int, array{time: string, available: bool, reason: ?string}>}
     */
    public function slots(ProviderProfile $provider, string $date, ?int $ignoreBookingId = null, int $minutes = 60): array
    {
        if ($this->dayOff($provider, $date)) {
            return [
                'date' => $date, 'hasHours' => $provider->availability()->where('is_available', true)->exists(),
                'dayOff' => true, 'closed' => 'day-off', 'minutes' => $minutes, 'gapMinutes' => self::GAP_MINUTES, 'slots' => [],
            ];
        }
        $windows = $this->windows($provider, $date);
        $times = [];
        foreach ($windows ?? collect([['start' => self::DEFAULT_FIRST, 'end' => null]]) as $window) {
            $t = CarbonImmutable::parse("{$date} {$window['start']}", Booking::TIMEZONE);
            $end = $window['end']
                ? CarbonImmutable::parse("{$date} {$window['end']}", Booking::TIMEZONE)
                : CarbonImmutable::parse("{$date} ".self::DEFAULT_LAST, Booking::TIMEZONE)->addMinute(); // last slot included
            for (; $t->lessThan($end); $t = $t->addMinutes(self::SLOT_MINUTES)) {
                $times[$t->format('H:i')] = $t;
            }
        }
        ksort($times);

        $busy = $this->busy($provider->id, $date, $ignoreBookingId);
        $slots = [];
        foreach ($times as $time => $at) {
            $reason = match (true) {
                ! $at->isFuture() => 'past',
                $this->overlap($busy, $time, $minutes) !== null => 'booked',
                ! $this->fits($windows, $time, $minutes) => 'too-long',
                default => null,
            };
            $slots[] = ['time' => $time, 'available' => $reason === null, 'reason' => $reason];
        }

        return [
            'date' => $date,
            'hasHours' => $windows !== null,
            'dayOff' => $windows !== null && $windows->isEmpty(),
            // Why there are no times: 'weekly' (not one of their working days) or 'day-off' (a date they took off).
            'closed' => $windows !== null && $windows->isEmpty() ? 'weekly' : null,
            'minutes' => $minutes,
            'gapMinutes' => self::GAP_MINUTES,
            'slots' => $slots,
        ];
    }

    /**
     * Throws a validation error (on $field) unless the provider can take a job of $minutes at $date $time:
     * within the booking window, in the future, starting and finishing inside their working hours (when
     * $checkHours), and not overlapping a job they already accepted (counting travel time between jobs).
     */
    public function ensureBookable(
        ProviderProfile $provider, string $date, string $time, string $field = 'booking_time',
        ?int $ignoreBookingId = null, bool $checkHours = true, int $minutes = 60,
    ): void {
        $today = now(Booking::TIMEZONE)->toDateString();
        $lastDay = now(Booking::TIMEZONE)->addDays(self::MAX_DAYS_AHEAD)->toDateString();
        if ($date < $today) {
            $this->fail($field, 'Please choose today or a later date.');
        }
        if ($date > $lastDay) {
            $this->fail($field, 'Bookings can be made up to '.self::MAX_DAYS_AHEAD.' days ahead.');
        }

        $start = CarbonImmutable::parse("{$date} {$time}", Booking::TIMEZONE);
        if (! $start->isFuture()) {
            $this->fail($field, 'Please choose a time later than now.');
        }

        if ($checkHours && ($off = $this->dayOff($provider, $date))) {
            $this->fail($field, 'The provider is not available on '.CarbonImmutable::parse($date)->format('M j')
                .($off->start_date->equalTo($off->end_date) ? '' : ' (off '.$off->label().')').'. Please choose another date.');
        }
        if ($checkHours) {
            $windows = $this->windows($provider, $date);
            if (! $this->startsWithin($windows, $time)) {
                $this->fail($field, 'The provider does not work at this time. Please choose one of the times shown.');
            }
            if (! $this->fits($windows, $time, $minutes)) {
                $this->fail($field, 'This job can take up to '.self::duration($minutes).', so it would run past the provider\'s working hours. '
                    .'Please choose an earlier time'.($minutes > 8 * 60 ? ', or book fewer per visit.' : '.'));
            }
        }

        if ($this->clash($provider->id, $date, $time, $minutes, $ignoreBookingId)) {
            $this->fail($field, 'The provider has another job around this time (counting '.self::GAP_MINUTES
                .' minutes to travel between jobs). Please choose another time.');
        }
    }

    /**
     * The accepted job that a job of $minutes at $date $time would overlap, counting GAP_MINUTES of travel
     * time between them, or null. $ignoreBookingId is left out (the booking being moved or accepted).
     */
    public function clash(int $providerId, string $date, string $time, int $minutes, ?int $ignoreBookingId = null): ?Booking
    {
        $hit = $this->overlap($this->busy($providerId, $date, $ignoreBookingId), $time, $minutes);

        return $hit ? Booking::find($hit['id']) : null;
    }

    /** For the provider: why a request can't be accepted (it overlaps $clash, an accepted job, counting travel time). */
    public static function clashMessage(Booking $clash): string
    {
        return sprintf('This overlaps your accepted job %s (%s, %s to %s). Leave at least %d minutes between jobs to travel. '
            .'Ask the resident for another time, or decline.',
            $clash->reference(), $clash->booking_date->format('M j'), $clash->scheduledAt()->format('g:i A'),
            $clash->endsAt()->format('g:i A'), self::GAP_MINUTES);
    }

    /** "45 minutes", "2 hours", "1 hour 30 minutes" */
    public static function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        $parts = array_filter([
            $hours ? $hours.' hour'.($hours === 1 ? '' : 's') : null,
            $rest ? $rest.' minutes' : null,
        ]);

        return implode(' ', $parts) ?: '0 minutes';
    }

    /** Whether a job may start at $time: inside a working window (or the default day). */
    private function startsWithin(?Collection $windows, string $time): bool
    {
        if ($windows === null) {
            return $time >= self::DEFAULT_FIRST && $time <= self::DEFAULT_LAST;
        }

        return $windows->contains(fn ($w) => $w['start'] <= $time && $time < $w['end']);
    }

    /** Whether a job of $minutes starting at $time also ends inside the same working window. */
    private function fits(?Collection $windows, string $time, int $minutes): bool
    {
        $start = self::minuteOfDay($time);
        $end = $start + $minutes;
        if ($windows === null) {
            return $this->startsWithin(null, $time) && $end <= self::minuteOfDay(self::DEFAULT_FINISH);
        }

        return $windows->contains(fn ($w) => self::minuteOfDay($w['start']) <= $start && $end <= self::minuteOfDay($w['end']));
    }

    /** The provider's day off that includes $date, if any. */
    public function dayOff(ProviderProfile $provider, string $date): ?ProviderDayOff
    {
        return $provider->daysOff()->covering($date)->first();
    }

    /** The barangays the provider works in (their own barangay if they never listed any). */
    public function serviceAreaIds(ProviderProfile $provider): array
    {
        $ids = $provider->serviceAreas()->pluck('barangays.id')->all();

        return $ids ?: array_filter([$provider->barangay_id]);
    }

    public function servesBarangay(ProviderProfile $provider, ?int $barangayId): bool
    {
        return $barangayId !== null && in_array($barangayId, $this->serviceAreaIds($provider), true);
    }

    /**
     * The provider's accepted jobs around $date as minute-of-day ranges: [['id', 'start', 'end'], ...].
     * Jobs from the day before that run past midnight are included (with times relative to $date).
     */
    private function busy(int $providerId, string $date, ?int $ignoreBookingId): Collection
    {
        $previous = CarbonImmutable::parse($date)->subDay()->toDateString();

        return Booking::query()->forProvider($providerId)
            ->whereDate('booking_date', '>=', $previous)
            ->whereDate('booking_date', '<=', $date)
            ->whereIn('status', Booking::BUSY_STATUSES)
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->get(['bookings.id', 'booking_date', 'booking_time', 'duration_minutes'])
            ->map(function (Booking $booking) use ($date) {
                $start = self::minuteOfDay(substr($booking->booking_time, 0, 5))
                    - ($booking->booking_date->toDateString() === $date ? 0 : 24 * 60);

                return ['id' => $booking->id, 'start' => $start, 'end' => $start + ($booking->duration_minutes ?: 60)];
            })
            ->filter(fn ($job) => $job['end'] > -self::GAP_MINUTES) // yesterday's jobs that end before today don't matter
            ->values();
    }

    /** The first busy range a job of $minutes at $time overlaps, keeping GAP_MINUTES free between jobs. */
    private function overlap(Collection $busy, string $time, int $minutes): ?array
    {
        $start = self::minuteOfDay($time);

        return $busy->first(fn ($job) => $start < $job['end'] + self::GAP_MINUTES && $job['start'] < $start + $minutes + self::GAP_MINUTES);
    }

    private static function minuteOfDay(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
