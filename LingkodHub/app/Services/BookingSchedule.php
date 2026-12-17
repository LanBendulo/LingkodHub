<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ProviderProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * When and where a provider can be booked: their weekly working hours, the jobs they have
 * already accepted, and the barangays they cover. Used for new bookings, rescheduling and
 * the time slots shown on the booking form, so all three agree.
 *
 * A provider without working hours can be booked from 6:00 AM to 8:00 PM any day.
 */
class BookingSchedule
{
    public const MAX_DAYS_AHEAD = 90;

    public const DEFAULT_FIRST = '06:00';

    public const DEFAULT_LAST = '20:00';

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
     * Every start time residents can pick on $date, each marked available or why not
     * ('past' or 'booked'). $ignoreBookingId leaves that booking's own slot free (for rescheduling it).
     *
     * @return array{date: string, hasHours: bool, dayOff: bool, slots: array<int, array{time: string, available: bool, reason: ?string}>}
     */
    public function slots(ProviderProfile $provider, string $date, ?int $ignoreBookingId = null): array
    {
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

        $taken = $this->takenTimes($provider->id, $date, $ignoreBookingId);
        $slots = [];
        foreach ($times as $time => $at) {
            $reason = ! $at->isFuture() ? 'past' : (in_array($time, $taken, true) ? 'booked' : null);
            $slots[] = ['time' => $time, 'available' => $reason === null, 'reason' => $reason];
        }

        return [
            'date' => $date,
            'hasHours' => $windows !== null,
            'dayOff' => $windows !== null && $windows->isEmpty(),
            'slots' => $slots,
        ];
    }

    /**
     * Throws a validation error (on $field) unless the provider can take a job at $date $time:
     * within the booking window, in the future, inside their working hours (when $checkHours),
     * and not at the same time as a job they already accepted.
     */
    public function ensureBookable(
        ProviderProfile $provider, string $date, string $time, string $field = 'booking_time',
        ?int $ignoreBookingId = null, bool $checkHours = true,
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

        if ($checkHours && ! $this->withinHours($provider, $date, $time)) {
            $this->fail($field, 'The provider does not work at this time. Please choose one of the times shown.');
        }

        if (in_array($time, $this->takenTimes($provider->id, $date, $ignoreBookingId), true)) {
            $this->fail($field, 'The provider is already booked at this time. Please choose another time.');
        }
    }

    public function withinHours(ProviderProfile $provider, string $date, string $time): bool
    {
        $windows = $this->windows($provider, $date);
        if ($windows === null) {
            return $time >= self::DEFAULT_FIRST && $time <= self::DEFAULT_LAST;
        }

        return $windows->contains(fn ($w) => $w['start'] <= $time && $time < $w['end']);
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

    /** Start times (HH:MM) on $date taken by jobs the provider has accepted. */
    private function takenTimes(int $providerId, string $date, ?int $ignoreBookingId): array
    {
        return Booking::query()->forProvider($providerId)
            ->whereDate('booking_date', $date)
            ->whereIn('status', Booking::BUSY_STATUSES)
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->pluck('booking_time')
            ->map(fn ($t) => substr($t, 0, 5))
            ->all();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
