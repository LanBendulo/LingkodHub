<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderSettlement;
use App\Models\Refund;

/**
 * What LingkodHub and a provider owe each other.
 *
 * - E-wallet jobs: the resident paid LingkodHub, so LingkodHub owes the provider what was paid minus the fee
 *   (including any paid extra charge after a price increase).
 * - Cash jobs: the provider kept all the cash, so they owe LingkodHub the platform fee.
 * - Refunds come out of the provider's share (LingkodHub keeps its fee). On e-wallet jobs they lower what LingkodHub
 *   owes; on cash jobs LingkodHub sends the resident the money the provider kept, so the provider owes it. That covers
 *   partial refunds on completed jobs and whole cash payments of cancelled bookings.
 * - Payouts (LingkodHub -> provider) and remittances (provider -> LingkodHub) settle the difference.
 *
 * A positive balance means LingkodHub owes the provider; negative means the provider owes LingkodHub.
 * Only completed jobs count (and cash refunds of cancelled bookings, above).
 */
class ProviderBalance
{
    public static function for(ProviderProfile $provider): array
    {
        $completed = fn () => Booking::query()->forProvider($provider->id)->where('status', Booking::STATUS_COMPLETED);

        $ewallet = $completed()->whereHas('payment', fn ($q) => $q
            ->whereIn('payment_method', Payment::EWALLETS)->where('status', Payment::PAID));
        $cash = $completed()->whereHas('payment', fn ($q) => $q
            ->where('payment_method', 'cash')->whereIn('status', [Payment::PENDING, Payment::PAID]));
        $refunds = fn (array $methods) => (float) Refund::query()
            ->whereHas('booking', fn ($q) => $q->forProvider($provider->id)->where('status', Booking::STATUS_COMPLETED)
                ->whereHas('payment', fn ($p) => $p->whereIn('payment_method', $methods)))
            ->sum('amount');

        // Everything actually paid by e-wallet on completed jobs (booking payments and extra charges), minus their fees.
        $ewalletPaid = (float) Payment::query()
            ->whereIn('payment_method', Payment::EWALLETS)->where('status', Payment::PAID)
            ->whereHas('booking', fn ($q) => $q->forProvider($provider->id)->where('status', Booking::STATUS_COMPLETED))
            ->sum('amount');
        $ewalletRefunds = $refunds(Payment::EWALLETS);
        $ewalletEarnings = $ewalletPaid - (float) (clone $ewallet)->sum('platform_fee') - $ewalletRefunds;
        $ewalletJobs = (clone $ewallet)->count();
        // What the resident handed over (more than the total if the price went down after the cash was recorded).
        $cashCollected = (float) Payment::query()->where('kind', Payment::KIND_BOOKING)->where('payment_method', 'cash')
            ->whereIn('status', [Payment::PENDING, Payment::PAID])
            ->whereHas('booking', fn ($q) => $q->forProvider($provider->id)->where('status', Booking::STATUS_COMPLETED))
            ->sum('amount');
        $cashFees = (float) (clone $cash)->sum('platform_fee');
        $cashJobs = (clone $cash)->count();
        // Cash LingkodHub refunds for the provider: part of a completed job, or all of a cancelled one.
        $cashPartRefunds = $refunds(['cash']);
        $cashCancelledRefunds = (float) Payment::query()->where('payment_method', 'cash')
            ->where(fn ($q) => $q->where('status', Payment::REFUNDED)
                ->orWhere(fn ($q) => $q->where('status', Payment::PAID)->whereHas('booking', fn ($b) => $b->whereIn('status', Booking::CLOSED_STATUSES))))
            ->whereHas('booking', fn ($q) => $q->forProvider($provider->id))
            ->sum('amount');
        $cashRefunds = $cashPartRefunds + $cashCancelledRefunds;

        $settled = ProviderSettlement::query()->where('provider_id', $provider->id)
            ->groupBy('direction')->selectRaw('direction, sum(amount) as total')->pluck('total', 'direction');
        $payouts = (float) ($settled[ProviderSettlement::PAYOUT] ?? 0);
        $remittances = (float) ($settled[ProviderSettlement::REMITTANCE] ?? 0);

        return [
            'ewalletEarnings' => round($ewalletEarnings, 2),
            'ewalletJobs' => $ewalletJobs,
            'cashCollected' => round($cashCollected, 2),
            'cashFees' => round($cashFees, 2),
            'cashJobs' => $cashJobs,
            // Refunds taken from the provider's share: already inside ewalletEarnings; cashRefunds are owed to LingkodHub.
            'ewalletRefunds' => round($ewalletRefunds, 2),
            'cashRefunds' => round($cashRefunds, 2),
            'payouts' => round($payouts, 2),
            'remittances' => round($remittances, 2),
            // What the provider earned after fees and refunds, however they were paid.
            'netEarnings' => round($ewalletEarnings + $cashCollected - $cashFees - $cashPartRefunds, 2),
            'balance' => round($ewalletEarnings - $cashFees - $cashRefunds - $payouts + $remittances, 2),
        ];
    }
}
