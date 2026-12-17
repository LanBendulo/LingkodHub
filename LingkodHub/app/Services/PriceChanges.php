<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\PriceAdjustment;
use App\Models\User;
use App\Notifications\BookingNotification;
use App\Notifications\PaymentNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Extra work agreed on site: while a job is in progress the provider proposes a new service price
 * (with a reason), and the resident approves or declines it. Only one proposal waits at a time.
 * On approval the booking total and its payment change (see PaymentService::applyPriceChange).
 */
class PriceChanges
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function propose(Booking $booking, User $provider, float $newPrice, string $reason): PriceAdjustment
    {
        $adjustment = DB::transaction(function () use ($booking, $provider, $newPrice, $reason) {
            $locked = $this->lockInProgress($booking, 'You can change the price while the job is in progress.');
            abort_if($this->pending($locked), 409, 'You already proposed a price change. Wait for the resident, or withdraw it first.');

            $current = $locked->servicePrice();
            if (abs($newPrice - $current) < 0.005) {
                throw ValidationException::withMessages(['price' => 'That is already the price. Enter the new total for your service.']);
            }
            if ($blocker = $this->payments->priceChangeBlocker($locked, $newPrice + (float) $locked->platform_fee)) {
                throw ValidationException::withMessages(['price' => $blocker]);
            }

            return $locked->priceAdjustments()->create([
                'proposed_by' => $provider->id, 'previous_price' => $current, 'proposed_price' => $newPrice,
                'reason' => $reason, 'status' => PriceAdjustment::PENDING,
            ]);
        });

        BookingNotification::send($booking->refresh(), BookingNotification::PRICE_PROPOSED, $this->summary($adjustment));

        return $adjustment;
    }

    public function withdraw(Booking $booking): PriceAdjustment
    {
        $adjustment = DB::transaction(function () use ($booking) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $pending = $this->pending($locked);
            abort_unless($pending, 409, 'There is no price change waiting for an answer.');
            $pending->update(['status' => PriceAdjustment::WITHDRAWN, 'responded_at' => now()]);

            return $pending;
        });

        BookingNotification::send($booking->refresh(), BookingNotification::PRICE_WITHDRAWN, $this->summary($adjustment));

        return $adjustment;
    }

    /** The resident's answer. Approving changes the booking total and the payment. */
    public function respond(Booking $booking, User $resident, bool $approve, ?string $note): PriceAdjustment
    {
        $adjustment = DB::transaction(function () use ($booking, $approve, $note) {
            $locked = $this->lockInProgress($booking, 'This job is no longer in progress, so the price can\'t be changed.');
            $pending = $this->pending($locked);
            abort_unless($pending, 409, 'There is no price change waiting for your answer.');

            if ($approve) {
                $newTotal = (float) $pending->proposed_price + (float) $locked->platform_fee;
                if ($blocker = $this->payments->priceChangeBlocker($locked, $newTotal)) {
                    abort(409, $blocker);
                }
                $locked->update(['total_amount' => $newTotal]);
                $this->payments->applyPriceChange($locked, $newTotal);
            }

            $pending->update([
                'status' => $approve ? PriceAdjustment::APPROVED : PriceAdjustment::DECLINED,
                'response_note' => $note, 'responded_at' => now(),
            ]);

            return $pending;
        });

        BookingNotification::send($booking->refresh(), $approve ? BookingNotification::PRICE_APPROVED : BookingNotification::PRICE_DECLINED,
            $this->summary($adjustment).($note ? " Note: {$note}" : ''));

        return $adjustment;
    }

    private function lockInProgress(Booking $booking, string $message): Booking
    {
        $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
        abort_unless($locked->status === Booking::STATUS_IN_PROGRESS, 409, $message);

        return $locked;
    }

    private function pending(Booking $booking): ?PriceAdjustment
    {
        return $booking->priceAdjustments()->where('status', PriceAdjustment::PENDING)->lockForUpdate()->first();
    }

    /** "₱370.00 → ₱520.00 (Replaced the faucet cartridge)". */
    private function summary(PriceAdjustment $adjustment): string
    {
        return PaymentNotification::peso($adjustment->previous_price).' → '.PaymentNotification::peso($adjustment->proposed_price)
            ." ({$adjustment->reason})";
    }
}
