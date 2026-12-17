<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to a payment goes through here, so the rules live in one place.
 *
 * Today GCash and Maya are "manual": the resident sends money to LingkodHub's account and an
 * admin checks the reference number. A gateway such as PayMongo can be added later as another
 * way to reach markPaid() (from its webhook) without changing the rest of the flow.
 */
class PaymentService
{
    /** The resident sent an e-wallet payment and gives the reference number for an admin to check. */
    public function submitReference(Booking $booking, string $reference): Payment
    {
        $payment = DB::transaction(function () use ($booking, $reference) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $payment = $this->lockedPayment($locked);

            abort_unless($payment->isEwallet(), 409, 'This booking is paid in cash to the provider.');
            abort_unless(in_array($locked->status, Booking::PAYABLE_STATUSES, true), 409,
                $locked->status === Booking::STATUS_PENDING
                    ? 'Please wait for the provider to accept the booking before paying.'
                    : "This booking is {$locked->status}, so it can't be paid.");
            abort_unless($payment->stage($locked) === Payment::STAGE_AWAITING_PAYMENT, 409,
                $payment->status === Payment::PAID ? 'This booking is already paid.' : 'Your payment is already being checked.');

            if (Payment::query()->where('reference_number', $reference)->exists()) {
                throw ValidationException::withMessages(['reference_number' => 'This reference number has already been used.']);
            }

            $payment->update(['reference_number' => $reference, 'submitted_at' => now(), 'remarks' => null]);

            return $payment;
        });

        PaymentNotification::toAdmins($payment, PaymentNotification::SUBMITTED);

        return $payment;
    }

    /** An admin found the e-wallet payment in LingkodHub's account. */
    public function verify(Payment $payment, User $admin): Payment
    {
        $payment = DB::transaction(function () use ($payment, $admin) {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            abort_unless($locked->stage() === Payment::STAGE_FOR_VERIFICATION, 409, 'This payment is not waiting to be checked.');

            return $this->markPaid($locked, $admin);
        });

        PaymentNotification::send($payment, PaymentNotification::VERIFIED);
        if ($payment->stage() === Payment::STAGE_REFUND_DUE) {
            PaymentNotification::toAdmins($payment, PaymentNotification::REFUND_DUE);
        } else {
            PaymentNotification::send($payment, PaymentNotification::RECEIVED);
        }

        return $payment;
    }

    /** An admin could not find the payment: the resident can send a new reference number. */
    public function reject(Payment $payment, string $reason): Payment
    {
        $payment = DB::transaction(function () use ($payment, $reason) {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            abort_unless($locked->stage() === Payment::STAGE_FOR_VERIFICATION, 409, 'This payment is not waiting to be checked.');

            $closed = in_array($locked->booking->status, Booking::CLOSED_STATUSES, true);
            $locked->update([
                'reference_number' => null, // free the number so it can be entered again if it was mistyped
                'submitted_at' => null,
                'remarks' => "Reference {$locked->reference_number}: {$reason}",
                'status' => $closed ? Payment::FAILED : Payment::PENDING,
            ]);

            return $locked;
        });

        PaymentNotification::send($payment, PaymentNotification::REJECTED, $reason);

        return $payment;
    }

    /** The provider received the cash from the resident. */
    public function confirmCash(Booking $booking, User $provider): Payment
    {
        $payment = DB::transaction(function () use ($booking, $provider) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $payment = $this->lockedPayment($locked);

            abort_if($payment->isEwallet(), 409, "This booking is paid by {$payment->methodLabel()} through LingkodHub.");
            abort_unless(in_array($locked->status, [Booking::STATUS_IN_PROGRESS, Booking::STATUS_COMPLETED], true), 409,
                'You can confirm the cash payment once the job has started.');
            abort_unless($payment->stage($locked) === Payment::STAGE_CASH_DUE, 409, 'This payment is already recorded.');

            return $this->markPaid($payment, $provider);
        });

        PaymentNotification::send($payment, PaymentNotification::CASH_CONFIRMED);

        return $payment;
    }

    /** An admin sent the money back to a resident whose paid booking was cancelled. */
    public function refund(Payment $payment, User $admin, ?string $reference): Payment
    {
        $payment = DB::transaction(function () use ($payment, $admin, $reference) {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            abort_unless($locked->stage() === Payment::STAGE_REFUND_DUE, 409, 'This payment has no refund due.');

            $locked->update([
                'status' => Payment::REFUNDED,
                'refunded_at' => now(),
                'refund_reference' => $reference,
                'refunded_by' => $admin->id,
            ]);

            return $locked;
        });

        PaymentNotification::send($payment, PaymentNotification::REFUNDED);

        return $payment;
    }

    /**
     * The booking was cancelled or declined (call inside its transaction). Unpaid payments are closed;
     * a payment that is being checked stays for the admin; a paid one becomes a refund.
     * Returns the payment if a refund is now due, so the caller can tell the admins after saving.
     */
    public function bookingClosed(Booking $booking): ?Payment
    {
        $payment = $this->latestPayment($booking);
        if (! $payment) {
            return null;
        }

        if ($payment->status === Payment::PENDING && ! $payment->submitted_at) {
            $payment->update(['status' => Payment::FAILED]);
        }

        return $payment->status === Payment::PAID ? $payment : null;
    }

    public function notifyRefundDue(?Payment $payment): void
    {
        if ($payment) {
            PaymentNotification::toAdmins($payment->refresh(), PaymentNotification::REFUND_DUE);
        }
    }

    /** The one place a payment becomes paid (by an admin, the provider, or later a gateway webhook). */
    private function markPaid(Payment $payment, ?User $by): Payment
    {
        $payment->update(['status' => Payment::PAID, 'paid_at' => now(), 'confirmed_by' => $by?->id]);

        return $payment;
    }

    private function lockedPayment(Booking $booking): Payment
    {
        $payment = $this->latestPayment($booking);
        abort_unless($payment, 409, 'This booking has no payment record.');

        return $payment;
    }

    /**
     * The booking's payment, locked. (Not through the latestOfMany relation:
     * PostgreSQL does not allow FOR UPDATE on its GROUP BY subquery.)
     */
    private function latestPayment(Booking $booking): ?Payment
    {
        return Payment::query()->where('booking_id', $booking->id)->latest('id')->lockForUpdate()->first();
    }
}
