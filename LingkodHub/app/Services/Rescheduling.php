<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingReschedule;
use App\Models\User;
use App\Notifications\BookingNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moving a booking to another date/time.
 *
 * - Before the provider accepts, the resident just changes it (the provider is told).
 * - After that, the resident or the provider asks for a new time and the other side accepts or declines.
 *   One open request at a time; it lapses if the proposed time passes or the job starts or closes.
 *
 * Residents can only pick times inside the provider's working hours; a provider may offer any time.
 * Nobody can move a job onto a time the provider already has another accepted job.
 */
class Rescheduling
{
    public function __construct(private BookingSchedule $schedule)
    {
    }

    /** The resident changes the date/time of a request the provider has not answered yet. */
    public function changePending(Booking $booking, User $resident, string $date, string $time, ?string $reason): void
    {
        $record = DB::transaction(function () use ($booking, $resident, $date, $time, $reason) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            abort_unless($locked->status === Booking::STATUS_PENDING, 409,
                'The provider has already answered this request. Ask for a new time instead.');
            $this->ensureDifferent($locked, $date, $time);
            $this->schedule->ensureBookable($locked->providerService->provider, $date, $time, 'time', $locked->id,
                minutes: $locked->duration_minutes);

            $duplicate = Booking::query()
                ->where('resident_id', $locked->resident_id)
                ->where('provider_service_id', $locked->provider_service_id)
                ->whereKeyNot($locked->id)
                ->whereDate('booking_date', $date)
                ->where('booking_time', "{$time}:00")
                ->whereIn('status', [Booking::STATUS_PENDING, ...Booking::BUSY_STATUSES])
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['time' => 'You already have a booking for this service at this time.']);
            }

            $record = $this->record($locked, $resident, 'resident', $date, $time, $reason, BookingReschedule::CHANGED);
            $this->move($locked, $date, $time);

            return $record;
        });

        BookingNotification::sendTo($booking->refresh(), 'provider', BookingNotification::RESCHEDULED, $record->summary());
    }

    /** Asks the other side to move an accepted job. $role is 'resident' or 'provider'. */
    public function request(Booking $booking, User $by, string $role, string $date, string $time, ?string $reason): void
    {
        $record = DB::transaction(function () use ($booking, $by, $role, $date, $time, $reason) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            abort_unless(in_array($locked->status, Booking::UPCOMING_STATUSES, true), 409,
                "This booking can't be rescheduled (it is {$locked->status}).");
            abort_if($locked->reschedules()->where('status', BookingReschedule::PENDING)->exists(), 409,
                'There is already a new time waiting for an answer.');
            $this->ensureDifferent($locked, $date, $time);
            $this->schedule->ensureBookable($locked->providerService->provider, $date, $time, 'time', $locked->id, $role === 'resident',
                $locked->duration_minutes);

            return $this->record($locked, $by, $role, $date, $time, $reason, BookingReschedule::PENDING);
        });

        BookingNotification::sendTo($booking->refresh(), $this->other($role), BookingNotification::RESCHEDULE_REQUESTED, $record->summary());
    }

    /** The side that asked takes the request back. */
    public function withdraw(Booking $booking, string $role): void
    {
        $record = DB::transaction(function () use ($booking, $role) {
            $request = $this->lockedPending($booking);
            abort_unless($request && $request->requested_by_role === $role, 409, 'There is no request of yours to withdraw.');
            $request->update(['status' => BookingReschedule::WITHDRAWN, 'responded_at' => now()]);

            return $request;
        });

        BookingNotification::sendTo($booking->refresh(), $this->other($role), BookingNotification::RESCHEDULE_WITHDRAWN, $record->summary());
    }

    /** The other side accepts (the booking moves) or declines (it stays). */
    public function respond(Booking $booking, string $role, bool $accept, ?string $note): void
    {
        $record = DB::transaction(function () use ($booking, $role, $accept, $note) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $request = $this->lockedPending($locked);
            abort_unless($request && $request->requested_by_role !== $role, 409, 'There is no new time waiting for your answer.');

            if ($accept) {
                $date = $request->proposed_date->format('Y-m-d');
                $time = substr($request->proposed_time, 0, 5);
                // Times may have filled up since it was asked. Hours only bind what residents ask for.
                $this->schedule->ensureBookable($locked->providerService->provider, $date, $time, 'time', $locked->id,
                    $request->requested_by_role === 'resident', $locked->duration_minutes);
                $this->move($locked, $date, $time);
            }
            $request->update([
                'status' => $accept ? BookingReschedule::ACCEPTED : BookingReschedule::DECLINED,
                'response_note' => $note,
                'responded_at' => now(),
            ]);

            return $request;
        });

        $summary = $record->summary().($note ? " Note: {$note}" : '');
        BookingNotification::sendTo($booking->refresh(), $record->requested_by_role,
            $accept ? BookingNotification::RESCHEDULE_ACCEPTED : BookingNotification::RESCHEDULE_DECLINED, $summary);
    }

    /** Requests whose proposed time has passed without an answer (run by bookings:sweep). */
    public function expireStale(?Carbon $now = null): int
    {
        $now ??= now();
        $done = 0;
        $candidates = BookingReschedule::query()->where('status', BookingReschedule::PENDING)
            ->whereDate('proposed_date', '<=', $now->copy()->tz(Booking::TIMEZONE)->toDateString())
            ->get()
            ->filter(fn ($r) => Carbon::parse($r->proposed_date->format('Y-m-d').' '.$r->proposed_time, Booking::TIMEZONE)->lessThanOrEqualTo($now));

        foreach ($candidates as $request) {
            $updated = BookingReschedule::query()->whereKey($request->id)->where('status', BookingReschedule::PENDING)
                ->update(['status' => BookingReschedule::EXPIRED, 'response_note' => 'The proposed time passed without an answer.',
                    'responded_at' => $now, 'updated_at' => $now]);
            if ($updated) {
                BookingNotification::sendTo($request->booking, $request->requested_by_role, BookingNotification::RESCHEDULE_EXPIRED, $request->summary());
                $done++;
            }
        }

        return $done;
    }

    private function lockedPending(Booking $booking): ?BookingReschedule
    {
        return BookingReschedule::query()->where('booking_id', $booking->id)
            ->where('status', BookingReschedule::PENDING)->lockForUpdate()->first();
    }

    private function record(Booking $booking, User $by, string $role, string $date, string $time, ?string $reason, string $status): BookingReschedule
    {
        return $booking->reschedules()->create([
            'requested_by' => $by->id,
            'requested_by_role' => $role,
            'previous_date' => $booking->booking_date->format('Y-m-d'),
            'previous_time' => $booking->booking_time,
            'proposed_date' => $date,
            'proposed_time' => "{$time}:00",
            'reason' => $reason,
            'status' => $status,
            'responded_at' => $status === BookingReschedule::CHANGED ? now() : null,
        ]);
    }

    /** New date/time; reminders are sent again for the new time. */
    private function move(Booking $booking, string $date, string $time): void
    {
        $booking->forceFill([
            'booking_date' => $date,
            'booking_time' => "{$time}:00",
            'response_reminder_sent_at' => null,
            'reminder_sent_at' => null,
            'overdue_notified_at' => null,
        ])->save();
    }

    private function ensureDifferent(Booking $booking, string $date, string $time): void
    {
        if ($booking->booking_date->format('Y-m-d') === $date && substr($booking->booking_time, 0, 5) === $time) {
            throw ValidationException::withMessages(['time' => 'This is already the booked date and time.']);
        }
    }

    private function other(string $role): string
    {
        return $role === 'resident' ? 'provider' : 'resident';
    }
}
