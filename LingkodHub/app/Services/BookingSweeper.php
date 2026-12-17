<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Setting;
use App\Notifications\BookingNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Time-based booking upkeep, run every few minutes by the scheduler (php artisan bookings:sweep):
 *
 * - Reminds the provider to answer a request when the appointment is near.
 * - Expires requests the provider never answered before the appointment time.
 * - Reminds the resident and provider of an accepted job the day before.
 * - Nudges both when an accepted job is an hour late and still not started.
 * - Confirms a job the provider marked done once the resident has not answered for 48 hours.
 * - Lets a request for a new date/time lapse once that time has passed unanswered.
 * - Marks an accepted job as a no-show when it still has not started a day after its time,
 *   which frees the provider's time slot and makes any e-wallet payment due for a refund.
 *
 * Every change locks the booking and checks again, so a provider pressing "Start" at the same moment wins cleanly.
 */
class BookingSweeper
{
    public const RESPONSE_REMINDER_HOURS = 12;

    public const REMINDER_HOURS = 24;

    public const OVERDUE_AFTER_MINUTES = 60;

    public const NO_SHOW_AFTER_HOURS = 24;

    public function __construct(
        private PaymentService $payments, private BookingCompletion $completion, private Rescheduling $rescheduling,
    )
    {
    }

    /** @return array<string, int> how many bookings each step handled */
    public function run(?Carbon $now = null): array
    {
        $now ??= now();

        return [
            'expired' => $this->expireUnanswered($now),
            'noShows' => $this->markNoShows($now),
            'responseReminders' => $this->remindToRespond($now),
            'reminders' => $this->remindUpcoming($now),
            'overdue' => $this->flagOverdue($now),
            'autoConfirmed' => $this->autoConfirm($now),
            'reschedulesExpired' => $this->rescheduling->expireStale($now),
        ];
    }

    private function expireUnanswered(Carbon $now): int
    {
        $due = $this->candidates([Booking::STATUS_PENDING], $now->copy()->subDay(), $now->copy()->addDay())
            ->filter(fn (Booking $b) => $b->scheduledAt()->lessThanOrEqualTo($now));

        return $this->close($due, Booking::STATUS_EXPIRED, [Booking::STATUS_PENDING],
            'The provider did not respond before the appointment time.',
            fn (Booking $b) => $b->scheduledAt()->lessThanOrEqualTo($now),
            BookingNotification::EXPIRED);
    }

    private function markNoShows(Carbon $now): int
    {
        $cutoff = $now->copy()->subHours(self::NO_SHOW_AFTER_HOURS);
        $due = $this->candidates(Booking::UPCOMING_STATUSES, null, $now->copy()->addDay())
            ->filter(fn (Booking $b) => $b->scheduledAt()->lessThanOrEqualTo($cutoff));

        return $this->close($due, Booking::STATUS_NO_SHOW, Booking::UPCOMING_STATUSES,
            'The job was never started.',
            fn (Booking $b) => $b->scheduledAt()->lessThanOrEqualTo($cutoff),
            BookingNotification::NO_SHOW);
    }

    /** Jobs marked done that the resident never confirmed or reported. */
    private function autoConfirm(Carbon $now): int
    {
        return Booking::query()
            ->where('status', Booking::STATUS_FOR_CONFIRMATION)
            ->where(fn ($q) => $q->where('auto_confirm_at', '<=', $now)
                // Not expected (the deadline is saved when the job is marked done), but never leave a job waiting.
                ->orWhere(fn ($q) => $q->whereNull('auto_confirm_at')
                    ->where('marked_done_at', '<=', $now->copy()->subHours(Setting::confirmWithinHours()))))
            ->orderBy('marked_done_at')->orderBy('id')
            ->get()
            ->filter(fn (Booking $booking) => $this->completion->autoConfirm($booking))
            ->count();
    }

    private function remindToRespond(Carbon $now): int
    {
        $until = $now->copy()->addHours(self::RESPONSE_REMINDER_HOURS);

        // Not for requests made in the last hour: the provider has only just been told about them.
        return $this->notifyOnce($now, [Booking::STATUS_PENDING], 'response_reminder_sent_at',
            fn (Booking $b) => self::within($b, $now, $until) && $b->created_at->lessThanOrEqualTo($now->copy()->subHour()),
            BookingNotification::RESPONSE_REMINDER);
    }

    private function remindUpcoming(Carbon $now): int
    {
        $until = $now->copy()->addHours(self::REMINDER_HOURS);

        // Not for jobs accepted in the last hour: "Booking accepted" has only just been sent.
        return $this->notifyOnce($now, Booking::UPCOMING_STATUSES, 'reminder_sent_at',
            fn (Booking $b) => self::within($b, $now, $until) && $b->updated_at->lessThanOrEqualTo($now->copy()->subHour()),
            BookingNotification::REMINDER);
    }

    private function flagOverdue(Carbon $now): int
    {
        $lateFrom = $now->copy()->subMinutes(self::OVERDUE_AFTER_MINUTES);

        return $this->notifyOnce($now, Booking::UPCOMING_STATUSES, 'overdue_notified_at',
            fn (Booking $b) => $b->scheduledAt()->lessThanOrEqualTo($lateFrom),
            BookingNotification::OVERDUE);
    }

    /** The appointment is after $from and no later than $until. */
    private static function within(Booking $booking, Carbon $from, Carbon $until): bool
    {
        $at = $booking->scheduledAt();

        return $at->greaterThan($from) && $at->lessThanOrEqualTo($until);
    }

    /**
     * Bookings in $statuses whose date is between $from and $to (Davao calendar dates).
     * The exact time is checked afterwards in PHP, since the date and time are stored separately.
     */
    private function candidates(array $statuses, ?Carbon $from, Carbon $to, ?string $unsentColumn = null): Collection
    {
        return Booking::query()
            ->whereIn('status', $statuses)
            ->when($from, fn ($q) => $q->whereDate('booking_date', '>=', $from->copy()->tz(Booking::TIMEZONE)->toDateString()))
            ->whereDate('booking_date', '<=', $to->copy()->tz(Booking::TIMEZONE)->toDateString())
            ->when($unsentColumn, fn ($q) => $q->whereNull($unsentColumn))
            ->orderBy('booking_date')->orderBy('booking_time')->orderBy('id')
            ->get();
    }

    /** Moves each booking to $to (with the row locked and the condition checked again), then tells both sides. */
    private function close(Collection $bookings, string $to, array $from, string $remarks, callable $stillDue, string $event): int
    {
        $done = 0;
        foreach ($bookings as $booking) {
            $result = DB::transaction(function () use ($booking, $to, $from, $remarks, $stillDue) {
                $locked = Booking::query()->lockForUpdate()->find($booking->id);
                if (! $locked || ! in_array($locked->status, $from, true) || ! $stillDue($locked)) {
                    return false;
                }
                $locked->cancel_reason = $remarks;
                $locked->changeStatus($to, null, $remarks);

                return ['refundDue' => $this->payments->bookingClosed($locked)];
            });

            if ($result === false) {
                continue;
            }
            BookingNotification::sendToBoth($booking->refresh(), $event);
            $this->payments->notifyRefundDue($result['refundDue']);
            $done++;
        }

        return $done;
    }

    /** Sends $event once per booking, recording it in $column so the next run skips it. */
    private function notifyOnce(Carbon $now, array $statuses, string $column, callable $due, string $event): int
    {
        $bookings = $this->candidates($statuses, $now->copy()->subDays(2), $now->copy()->addDays(2), $column)->filter($due);

        $done = 0;
        foreach ($bookings as $booking) {
            // Claim it first (only if nobody else has), so two overlapping runs can't both send it.
            // toBase(): leave updated_at alone, it marks the last real change.
            $claimed = Booking::query()->whereKey($booking->id)->whereIn('status', $statuses)->whereNull($column)
                ->toBase()->update([$column => $now]);
            if (! $claimed) {
                continue;
            }

            $booking->refresh();
            $event === BookingNotification::RESPONSE_REMINDER
                ? BookingNotification::send($booking, $event)
                : BookingNotification::sendToBoth($booking, $event);
            $done++;
        }

        return $done;
    }
}
