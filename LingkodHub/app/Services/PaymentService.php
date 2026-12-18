<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\PaymentNotification;
use App\Notifications\RefundNotification;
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
        [$payment, $refund] = DB::transaction(function () use ($payment, $admin) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($payment->booking_id);
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            abort_unless($locked->stage($booking) === Payment::STAGE_FOR_VERIFICATION, 409, 'This payment is not waiting to be checked.');
            $this->markPaid($locked, $admin);
            // Checked only after the job was done, and the price had gone down meanwhile: send back the difference.
            $refund = $booking->status === Booking::STATUS_COMPLETED ? $this->settleOverpayment($booking) : null;

            return [$locked, $refund];
        });

        PaymentNotification::send($payment, PaymentNotification::VERIFIED);
        RefundNotification::due($refund);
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

    /** An admin sent a partial refund back to the resident. */
    public function sendPartRefund(Refund $refund, User $admin, ?string $reference): Refund
    {
        $refund = DB::transaction(function () use ($refund, $admin, $reference) {
            $locked = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            abort_if($locked->refunded_at !== null, 409, 'This refund has already been sent.');
            $locked->update(['refunded_at' => now(), 'refund_reference' => $reference, 'refunded_by' => $admin->id]);

            return $locked;
        });

        RefundNotification::sent($refund);

        return $refund;
    }

    /**
     * The job is done (call inside the booking's transaction, with the booking locked): if the resident paid more than
     * the final total (the price went down after they paid, or an admin took an amount off), the difference is
     * refunded. Each call only adds what is not refunded yet. Returns the new refund, if any.
     */
    public function settleOverpayment(Booking $booking, string $source = Refund::SOURCE_PRICE_CHANGE, ?string $reason = null, ?User $by = null): ?Refund
    {
        $paid = (float) $this->lockedPayments($booking)->where('status', Payment::PAID)->sum('amount');
        $refunded = (float) Refund::query()->where('booking_id', $booking->id)->sum('amount');
        $over = round($paid - (float) $booking->total_amount - $refunded, 2);
        if ($over < 0.01) {
            return null;
        }

        return Refund::create([
            'booking_id' => $booking->id, 'amount' => $over, 'source' => $source, 'created_by' => $by?->id,
            'reason' => $reason ?? 'The final price is '.PaymentNotification::peso($booking->total_amount)
                .((float) $booking->platform_fee > 0 ? ' (with the platform fee)' : '').', but '.PaymentNotification::peso($paid).' was paid.',
        ]);
    }

    /**
     * What the resident has paid above the current total while the job is still under way: it is refunded once
     * the job is done (see settleOverpayment).
     */
    public static function pendingOverpayment(Booking $booking): float
    {
        if ($booking->status === Booking::STATUS_COMPLETED || in_array($booking->status, Booking::CLOSED_STATUSES, true)) {
            return 0.0;
        }
        $payments = collect([$booking->payment])->merge($booking->extraPayments)->filter();
        $paid = (float) $payments->filter(fn (Payment $p) => $p->isSent())->sum('amount');

        return max(0.0, round($paid - (float) $booking->total_amount, 2));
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
     * Once the provider has recorded the cash, the price can still go down (the difference is refunded when the job
     * is done) but not up. E-wallet: up is an extra payment; below what was sent, the difference is refunded.
     */
    public function priceChangeBlocker(Booking $booking, float $newTotal): ?string
    {
        $main = Payment::query()->where('booking_id', $booking->id)->where('kind', Payment::KIND_BOOKING)->orderByDesc('id')->first();
        if (! $main) {
            return 'This booking has no payment record.';
        }

        return ! $main->isEwallet() && $main->status !== Payment::PENDING && $newTotal > (float) $main->amount + 0.001
            ? 'The resident has already paid '.PaymentNotification::peso($main->amount).' in cash, so the total can\'t go above that. '
                .'It can still go down: LingkodHub then refunds the difference.'
            : null;
    }

    /**
     * The total became $newTotal (call inside the booking's transaction, after priceChangeBlocker).
     * Not paid yet: the payment amount changes. E-wallet already sent: a rise is an extra payment.
     * Paid more than the new total: nothing changes now; the difference is refunded when the job is done.
     * Returns the payment the resident now has to send, if any.
     */
    public function applyPriceChange(Booking $booking, float $newTotal): ?Payment
    {
        $payments = $this->lockedPayments($booking);
        $main = $payments->firstWhere('kind', Payment::KIND_BOOKING);

        if (! $main->isEwallet()) {
            if ($main->status === Payment::PENDING) {
                $main->update(['amount' => $newTotal]);
            }

            return null;
        }
        if (! $main->isSent()) {
            $main->update(['amount' => $newTotal]);

            return $main;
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
