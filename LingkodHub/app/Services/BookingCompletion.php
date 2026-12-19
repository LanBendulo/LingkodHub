<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\BookingImage;
use App\Models\PriceAdjustment;
use App\Models\Refund;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\BookingNotification;
use App\Notifications\DisputeNotification;
use App\Notifications\PaymentNotification;
use App\Notifications\RefundNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The end of a job, after the provider marks it done:
 * the resident confirms (or it is confirmed automatically), or reports a problem that an admin resolves.
 * A problem can also be reported up to BookingDispute::LATE_REPORT_DAYS days after the job was completed;
 * then the job stays completed and the admin either closes the report or sends an amount back.
 * The provider can answer a report once, with photos.
 * Also lets admins cancel a booking that is still active.
 *
 * Each change locks the booking, checks its status again, then notifies people once it is saved.
 * When a job becomes completed, anything paid above the final total is refunded (PaymentService::settleOverpayment).
 */
class BookingCompletion
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function confirm(Booking $booking, User $resident): Booking
    {
        $refund = $this->change($booking, [Booking::STATUS_FOR_CONFIRMATION], 'This job is not waiting for your confirmation.',
            function (Booking $locked) use ($resident) {
                $locked->changeStatus(Booking::STATUS_COMPLETED, $resident, 'Confirmed by the resident.');

                return $this->payments->settleOverpayment($locked);
            });

        BookingNotification::send($booking->refresh(), BookingNotification::CONFIRMED);
        RefundNotification::due($refund);

        return $booking;
    }

    /** Called by the scheduled job once the auto-confirm deadline has passed without an answer from the resident. */
    public function autoConfirm(Booking $booking): bool
    {
        [$done, $refund] = DB::transaction(function () use ($booking) {
            $locked = Booking::query()->lockForUpdate()->find($booking->id);
            if (! $locked || $locked->status !== Booking::STATUS_FOR_CONFIRMATION || $locked->autoConfirmAt()?->isFuture()) {
                return [false, null];
            }
            $hours = $locked->marked_done_at && $locked->auto_confirm_at
                ? (int) round($locked->marked_done_at->diffInMinutes($locked->auto_confirm_at) / 60)
                : Setting::confirmWithinHours();
            $locked->changeStatus(Booking::STATUS_COMPLETED, null,
                "Confirmed automatically: the resident did not answer within {$hours} hours.");

            return [true, $this->payments->settleOverpayment($locked)];
        });

        if ($done) {
            BookingNotification::sendToBoth($booking->refresh(), BookingNotification::AUTO_CONFIRMED);
            RefundNotification::due($refund);
        }

        return $done;
    }

    /**
     * The resident reports a problem: while the job waits for their confirmation (the booking becomes 'disputed'),
     * or within a few days after it was completed (it stays 'completed').
     *
     * @param  array<UploadedFile>  $photos
     */
    public function report(Booking $booking, User $resident, string $reason, string $details, array $photos = []): BookingDispute
    {
        $dispute = $this->withPhotos(function (array &$stored) use ($booking, $resident, $reason, $details, $photos) {
            return DB::transaction(function () use ($booking, $resident, $reason, $details, $photos, &$stored) {
                $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                if ($locked->dispute()->exists()) {
                    abort(409, 'You have already reported a problem with this booking.');
                }

                $late = $locked->status === Booking::STATUS_COMPLETED;
                if ($late && ! $locked->lateReportUntil()?->isFuture()) {
                    abort(409, 'Problems can be reported up to '.BookingDispute::LATE_REPORT_DAYS.' days after the job is completed.');
                }
                if (! $late && $locked->status !== Booking::STATUS_FOR_CONFIRMATION) {
                    abort(409, 'You can report a problem once the provider marks the job as done.');
                }

                if (! $late) {
                    $locked->changeStatus(Booking::STATUS_DISPUTED, $resident, BookingDispute::REASONS[$reason]);
                }
                $dispute = $locked->dispute()->create([
                    'reported_by' => $resident->id, 'reason' => $reason, 'details' => $details,
                    'status' => BookingDispute::OPEN, 'after_completion' => $late,
                ]);
                $this->storePhotos($locked, $resident, BookingImage::STAGE_PROBLEM, $photos, $stored);

                return $dispute;
            });
        });

        BookingNotification::send($booking->refresh(), $dispute->after_completion ? BookingNotification::DISPUTED_LATE : BookingNotification::DISPUTED,
            $dispute->reasonLabel());
        DisputeNotification::toAdmins($dispute);

        return $dispute;
    }

    /**
     * The provider's one answer to an open report, with optional photos. The resident and the admins are told.
     *
     * @param  array<UploadedFile>  $photos
     */
    public function answer(Booking $booking, User $provider, string $text, array $photos = []): BookingDispute
    {
        $dispute = $this->withPhotos(function (array &$stored) use ($booking, $provider, $text, $photos) {
            return DB::transaction(function () use ($booking, $provider, $text, $photos, &$stored) {
                $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                $dispute = BookingDispute::query()->lockForUpdate()->where('booking_id', $locked->id)->first();
                abort_unless($dispute, 404, 'There is no reported problem on this booking.');
                abort_unless($dispute->isOpen(), 409, 'This report has already been resolved.');
                abort_if($dispute->responded_at !== null, 409, 'You have already answered this report.');

                $dispute->update(['response' => $text, 'responded_at' => now()]);
                $this->storePhotos($locked, $provider, BookingImage::STAGE_ANSWER, $photos, $stored);

                return $dispute;
            });
        });

        BookingNotification::sendTo($booking->refresh(), 'resident', BookingNotification::DISPUTE_ANSWERED);
        DisputeNotification::toAdmins($dispute, DisputeNotification::ANSWERED);

        return $dispute;
    }

    /**
     * Runs $save with a list it fills with the paths of stored files; if saving fails, those files are deleted
     * so none are left without a database row.
     */
    private function withPhotos(callable $save): mixed
    {
        $stored = [];
        try {
            return $save($stored);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);

            throw $e;
        }
    }

    /** @param  array<UploadedFile>  $photos */
    private function storePhotos(Booking $booking, User $by, string $stage, array $photos, array &$stored): void
    {
        foreach ($photos as $photo) {
            $path = $photo->store('booking-images', 'local'); // private disk
            $stored[] = $path;
            $booking->images()->create(['uploaded_by' => $by->id, 'image_path' => $path, 'stage' => $stage]);
        }
    }

    /**
     * An admin decides a report: the job counts as done ('completed'), or the booking is cancelled ('cancelled').
     * Done with a $reduction: that much comes off the service price (the provider's share; the fee stays). Whatever the
     * resident already paid above the new total is refunded; if they have not paid yet, they pay less.
     */
    public function resolve(BookingDispute $dispute, User $admin, string $outcome, string $notes, ?float $reduction = null): BookingDispute
    {
        $reduction = $outcome === Booking::STATUS_COMPLETED && $reduction ? round($reduction, 2) : null;
        if ($dispute->after_completion) {
            return $this->resolveLate($dispute, $admin, $outcome, $notes, $reduction);
        }

        [$refundDue, $refunds] = DB::transaction(function () use ($dispute, $admin, $outcome, $notes, $reduction) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($dispute->booking_id);
            $dispute = BookingDispute::query()->lockForUpdate()->findOrFail($dispute->id);
            abort_unless($dispute->status === BookingDispute::OPEN && $locked->status === Booking::STATUS_DISPUTED, 409,
                'This report has already been resolved.');

            if ($reduction !== null && $reduction > $locked->servicePrice() - 0.01) {
                throw ValidationException::withMessages(['amount' => 'The amount to take off must be less than the service price ('
                    .PaymentNotification::peso($locked->servicePrice()).'). To give everything back, cancel the booking instead.']);
            }

            $dispute->update([
                'status' => BookingDispute::RESOLVED, 'resolution' => $outcome, 'resolution_notes' => $notes,
                'price_reduction' => $reduction, 'resolved_by' => $admin->id, 'resolved_at' => now(),
            ]);
            if ($outcome === Booking::STATUS_CANCELLED) {
                $locked->cancel_reason = $notes;
                $locked->cancelled_by = 'admin';
                $locked->changeStatus($outcome, $admin, $notes);

                return [$this->payments->bookingClosed($locked), []];
            }

            $remarks = $reduction === null ? $notes
                : PaymentNotification::peso($reduction).' taken off the service price. '.$notes;
            $locked->changeStatus($outcome, $admin, $remarks);
            // A lower price agreed earlier is refunded first, so each refund shows its own reason.
            $refunds = [$this->payments->settleOverpayment($locked)];
            if ($reduction !== null) {
                $newTotal = round((float) $locked->total_amount - $reduction, 2);
                $locked->update(['total_amount' => $newTotal]);
                $this->payments->applyPriceChange($locked, $newTotal);
                $refunds[] = $this->payments->settleOverpayment($locked, Refund::SOURCE_DISPUTE, $notes, $admin);
            }

            return [null, array_filter($refunds)];
        });

        BookingNotification::sendToBoth($dispute->booking->refresh(), $outcome === Booking::STATUS_COMPLETED
            ? BookingNotification::RESOLVED_COMPLETED : BookingNotification::RESOLVED_CANCELLED,
            $reduction === null ? $notes : PaymentNotification::peso($reduction).' was taken off the service price. '.$notes);
        $this->payments->notifyRefundDue($refundDue);
        foreach ($refunds as $refund) {
            RefundNotification::due($refund);
        }

        return $dispute->refresh();
    }

    /**
     * A report made after the job was completed. The job stays completed: the admin closes the report with no change,
     * or sends an amount back (up to the whole service price), which comes off the provider's share; the fee stays.
     */
    private function resolveLate(BookingDispute $dispute, User $admin, string $outcome, string $notes, ?float $reduction): BookingDispute
    {
        if ($outcome !== Booking::STATUS_COMPLETED) {
            throw ValidationException::withMessages(['outcome' => 'This problem was reported after the job was completed, so the booking '
                .'stays completed. Close the report, or send an amount back.']);
        }

        $refund = DB::transaction(function () use ($dispute, $admin, $notes, $reduction) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($dispute->booking_id);
            $dispute = BookingDispute::query()->lockForUpdate()->findOrFail($dispute->id);
            abort_unless($dispute->isOpen(), 409, 'This report has already been resolved.');

            if ($reduction !== null && $reduction > $locked->servicePrice() + 0.001) {
                throw ValidationException::withMessages(['amount' => 'The amount to send back can be at most the service price ('
                    .PaymentNotification::peso($locked->servicePrice()).').']);
            }

            $dispute->update([
                'status' => BookingDispute::RESOLVED, 'resolution' => Booking::STATUS_COMPLETED, 'resolution_notes' => $notes,
                'price_reduction' => $reduction, 'resolved_by' => $admin->id, 'resolved_at' => now(),
            ]);
            if ($reduction === null) {
                return null;
            }

            $newTotal = round((float) $locked->total_amount - $reduction, 2);
            $locked->update(['total_amount' => $newTotal]);
            $this->payments->applyPriceChange($locked, $newTotal);

            return $this->payments->settleOverpayment($locked, Refund::SOURCE_DISPUTE, $notes, $admin);
        });

        BookingNotification::sendToBoth($dispute->booking->refresh(), BookingNotification::RESOLVED_LATE,
            $reduction === null ? $notes : PaymentNotification::peso($reduction).' sent back. '.$notes);
        RefundNotification::due($refund);

        return $dispute->refresh();
    }

    public function adminCancel(Booking $booking, User $admin, string $reason, array $from = Booking::ACTIVE_STATUSES): Booking
    {
        $refundDue = $this->change($booking, $from, null, function (Booking $locked) use ($admin, $reason) {
            $locked->cancel_reason = $reason;
            $locked->cancelled_by = 'admin';
            $locked->changeStatus(Booking::STATUS_CANCELLED, $admin, $reason);
            // A price change still waiting for an answer can't be approved any more.
            $locked->priceAdjustments()->where('status', PriceAdjustment::PENDING)
                ->update(['status' => PriceAdjustment::WITHDRAWN, 'responded_at' => now()]);

            return $this->payments->bookingClosed($locked);
        });

        BookingNotification::sendToBoth($booking->refresh(), BookingNotification::CANCELLED_BY_ADMIN, $reason);
        $this->payments->notifyRefundDue($refundDue);

        return $booking;
    }

    /** Runs $apply on the locked booking if its status is one of $from (otherwise 409). Returns what $apply returns. */
    private function change(Booking $booking, array $from, ?string $wrongStatus, callable $apply): mixed
    {
        return DB::transaction(function () use ($booking, $from, $wrongStatus, $apply) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            abort_unless(in_array($locked->status, $from, true), 409,
                $wrongStatus ?? "This booking can't be changed any more (it is {$locked->status}).");

            return $apply($locked);
        });
    }
}
