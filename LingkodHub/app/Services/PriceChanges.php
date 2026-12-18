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
 *
 * On a quote-based booking (an inspection), the first proposals are quotes: the price for the whole repair,
 * with the inspection fee already part of it. Declined, the resident owes the inspection fee only and the
 * provider can send a new quote. Once a quote is accepted, later proposals are ordinary price changes.
 */
class PriceChanges
{
    public function __construct(private PaymentService $payments)
    {
    }

    /** @param  array{labor: float, parts: array<int, array{name: string, quantity: int, price: float}>}|null  $breakdown  adds up to $newPrice */
    public function propose(Booking $booking, User $provider, float $newPrice, string $reason, ?array $breakdown = null): PriceAdjustment
    {
        $adjustment = DB::transaction(function () use ($booking, $provider, $newPrice, $reason, $breakdown) {
            $locked = $this->lockInProgress($booking, 'You can change the price while the job is in progress.');
            abort_if($this->pending($locked), 409, 'You already proposed a price change. Wait for the resident, or withdraw it first.');

            $current = $locked->servicePrice();
            $locked->load('priceAdjustments');
            $kind = $locked->quote_based && $locked->quoteStatus() !== 'approved'
                ? PriceAdjustment::KIND_QUOTE : PriceAdjustment::KIND_CHANGE;

            if ($kind === PriceAdjustment::KIND_QUOTE && $newPrice <= $current + 0.005) {
                throw ValidationException::withMessages(['price' => 'Your quote is the price for the whole repair, with the '
                    .PaymentNotification::peso($current).' inspection fee already part of it, so it must be more than '
                    .PaymentNotification::peso($current).'. If no repair is needed, finish the visit as inspection only.']);
            }
            if (abs($newPrice - $current) < 0.005) {
                throw ValidationException::withMessages(['price' => 'That is already the price. Enter the new total for your service.']);
            }
            if ($blocker = $this->payments->priceChangeBlocker($locked, $newPrice + (float) $locked->platform_fee)) {
                throw ValidationException::withMessages(['price' => $blocker]);
            }

            return $locked->priceAdjustments()->create([
                'kind' => $kind, 'proposed_by' => $provider->id, 'previous_price' => $current, 'proposed_price' => $newPrice,
                'labor_price' => $breakdown['labor'] ?? null, 'parts' => $breakdown ? $breakdown['parts'] : null,
                'reason' => $reason, 'status' => PriceAdjustment::PENDING,
            ]);
        });

        BookingNotification::send($booking->refresh(), $this->event($adjustment, 'proposed'), $this->summary($adjustment));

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

        BookingNotification::send($booking->refresh(), $this->event($adjustment, 'withdrawn'), $this->summary($adjustment));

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

        BookingNotification::send($booking->refresh(), $this->event($adjustment, $approve ? 'approved' : 'declined'),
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

    /**
     * "₱370.00 → ₱520.00 (Replaced the faucet cartridge)" for a price change;
     * "₱1,200.00 for the repair (Cracked pipe under the sink)" for a quote.
     * With parts listed, the split follows the price: "₱370.00 → ₱520.00, labour ₱400.00 + parts ₱120.00 (…)".
     */
    private function summary(PriceAdjustment $adjustment): string
    {
        $parts = $adjustment->hasBreakdown() && $adjustment->partsTotal() > 0
            ? ', labour '.PaymentNotification::peso($adjustment->labor_price).' + parts '.PaymentNotification::peso($adjustment->partsTotal())
            : '';
        if ($adjustment->kind === PriceAdjustment::KIND_QUOTE) {
            return PaymentNotification::peso($adjustment->proposed_price)." for the repair{$parts} ({$adjustment->reason})";
        }

        return PaymentNotification::peso($adjustment->previous_price).' → '.PaymentNotification::peso($adjustment->proposed_price)
            ."{$parts} ({$adjustment->reason})";
    }

    /** The notification for a step ('proposed', 'withdrawn', 'approved', 'declined') of a quote or a price change. */
    private function event(PriceAdjustment $adjustment, string $step): string
    {
        $quote = $adjustment->kind === PriceAdjustment::KIND_QUOTE;

        return match ($step) {
            'proposed' => $quote ? BookingNotification::QUOTE_SENT : BookingNotification::PRICE_PROPOSED,
            'withdrawn' => $quote ? BookingNotification::QUOTE_WITHDRAWN : BookingNotification::PRICE_WITHDRAWN,
            'approved' => $quote ? BookingNotification::QUOTE_APPROVED : BookingNotification::PRICE_APPROVED,
            'declined' => $quote ? BookingNotification::QUOTE_DECLINED : BookingNotification::PRICE_DECLINED,
        };
    }
}
