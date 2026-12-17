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
    /**
     * The resident sent an e-wallet payment and gives the reference number for an admin to check.
     * $paymentId picks which one (the booking's own payment or an extra charge); by default the first one still to pay.
     */
    public function submitReference(Booking $booking, string $reference, ?int $paymentId = null): Payment
    {
        $payment = DB::transaction(function () use ($booking, $reference, $paymentId) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $payments = $this->lockedPayments($locked);
            abort_if($payments->isEmpty(), 409, 'This booking has no payment record.');
            $payment = $paymentId
                ? $payments->firstWhere('id', $paymentId) ?? abort(404, 'Payment not found for this booking.')
                : ($payments->first(fn (Payment $p) => $p->stage($locked) === Payment::STAGE_AWAITING_PAYMENT)
                    ?? $payments->firstWhere('kind', Payment::KIND_BOOKING) ?? $payments->first());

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
            abort_unless(in_array($locked->status, Booking::STARTED_STATUSES, true), 409,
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
     * Returns the payments now due for a refund, so the caller can tell the admins after saving.
     *
     * @return array<int, Payment>
     */
    public function bookingClosed(Booking $booking): array
    {
        $refunds = [];
        foreach ($this->lockedPayments($booking) as $payment) {
            if ($payment->status === Payment::PENDING && ! $payment->submitted_at) {
                $payment->update(['status' => Payment::FAILED]);
            }
            if ($payment->status === Payment::PAID) {
                $refunds[] = $payment;
            }
        }

        return $refunds;
    }

    /** @param  array<int, Payment>|Payment|null  $payments */
    public function notifyRefundDue(array|Payment|null $payments): void
    {
        foreach (is_array($payments) ? $payments : array_filter([$payments]) as $payment) {
            PaymentNotification::toAdmins($payment->refresh(), PaymentNotification::REFUND_DUE);
        }
    }

    /**
     * Why the booking's total can't become $newTotal, or null if it can.
     * Cash: not once the provider has recorded the cash. E-wallet: never below what the resident already sent
     * (that would need a partial refund).
     */
    public function priceChangeBlocker(Booking $booking, float $newTotal): ?string
    {
        $payments = Payment::query()->where('booking_id', $booking->id)->orderBy('id')->get();
        $main = $payments->firstWhere('kind', Payment::KIND_BOOKING);
        if (! $main) {
            return 'This booking has no payment record.';
        }

        if (! $main->isEwallet()) {
            return $main->status === Payment::PENDING
                ? null
                : 'The cash payment has already been recorded, so the price can no longer be changed.';
        }

        $sent = (float) $payments->filter(fn (Payment $p) => $p->isSent())->sum('amount');

        return $newTotal + 0.001 < $sent
            ? 'The resident has already sent '.PaymentNotification::peso($sent).', so the total can\'t go below that.'
            : null;
    }

    /**
     * The resident approved a new total (call inside the booking's transaction, after priceChangeBlocker).
     * Cash, or e-wallet not sent yet: the payment amount changes. E-wallet already sent: the rest is an extra payment.
     * Returns the extra payment the resident now has to send, if any.
     */
    public function applyPriceChange(Booking $booking, float $newTotal): ?Payment
    {
        $payments = $this->lockedPayments($booking);
        $main = $payments->firstWhere('kind', Payment::KIND_BOOKING);

        if (! $main->isEwallet() || ! $main->isSent()) {
            $main->update(['amount' => $newTotal]);

            return $main->isEwallet() ? $main : null;
        }

        $sent = (float) $payments->filter(fn (Payment $p) => $p->isSent())->sum('amount');
        $remaining = round($newTotal - $sent, 2);
        $unsentExtra = $payments->first(fn (Payment $p) => $p->isExtra() && $p->status === Payment::PENDING && ! $p->submitted_at);

        if ($remaining <= 0) {
            $unsentExtra?->delete();

            return null;
        }
        if ($unsentExtra) {
            $unsentExtra->update(['amount' => $remaining, 'remarks' => null]);

            return $unsentExtra;
        }

        return Payment::create([
            'booking_id' => $booking->id, 'kind' => Payment::KIND_EXTRA, 'amount' => $remaining,
            'payment_method' => $main->payment_method, 'status' => Payment::PENDING,
        ]);
    }

    /** The one place a payment becomes paid (by an admin, the provider, or later a gateway webhook). */
    private function markPaid(Payment $payment, ?User $by): Payment
    {
        $payment->update(['status' => Payment::PAID, 'paid_at' => now(), 'confirmed_by' => $by?->id]);

        return $payment;
    }

    /** The booking's own payment (not an extra charge), locked. */
    private function lockedPayment(Booking $booking): Payment
    {
        $payment = $this->lockedPayments($booking)->firstWhere('kind', Payment::KIND_BOOKING);
        abort_unless($payment, 409, 'This booking has no payment record.');

        return $payment;
    }

    /**
     * All the booking's payments, oldest first, locked. (Not through the payment relation:
     * PostgreSQL does not allow FOR UPDATE on its GROUP BY subquery.)
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Payment>
     */
    private function lockedPayments(Booking $booking): \Illuminate\Database\Eloquent\Collection
    {
        return Payment::query()->where('booking_id', $booking->id)->orderBy('id')->lockForUpdate()->get();
    }
}
