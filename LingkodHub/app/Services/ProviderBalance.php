<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderSettlement;

/**
 * What LingkodHub and a provider owe each other.
 *
 * - E-wallet jobs: the resident paid LingkodHub, so LingkodHub owes the provider what was paid minus the fee
 *   (including any paid extra charge after a price increase).
 * - Cash jobs: the provider kept all the cash, so they owe LingkodHub the platform fee.
 * - Payouts (LingkodHub -> provider) and remittances (provider -> LingkodHub) settle the difference.
 *
 * A positive balance means LingkodHub owes the provider; negative means the provider owes LingkodHub.
 * Only completed jobs count.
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

        // Everything actually paid by e-wallet on completed jobs (booking payments and extra charges), minus their fees.
        $ewalletPaid = (float) Payment::query()
            ->whereIn('payment_method', Payment::EWALLETS)->where('status', Payment::PAID)
            ->whereHas('booking', fn ($q) => $q->forProvider($provider->id)->where('status', Booking::STATUS_COMPLETED))
            ->sum('amount');
        $ewalletEarnings = $ewalletPaid - (float) (clone $ewallet)->sum('platform_fee');
        $ewalletJobs = (clone $ewallet)->count();
        $cashCollected = (float) (clone $cash)->sum('total_amount');
        $cashFees = (float) (clone $cash)->sum('platform_fee');
        $cashJobs = (clone $cash)->count();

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
            'payouts' => round($payouts, 2),
            'remittances' => round($remittances, 2),
            // What the provider earned after fees, however they were paid.
            'netEarnings' => round($ewalletEarnings + $cashCollected - $cashFees, 2),
            'balance' => round($ewalletEarnings - $cashFees - $payouts + $remittances, 2),
        ];
    }
}
