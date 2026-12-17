<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderSettlement;
use Illuminate\Support\Facades\DB;

/**
 * What LingkodHub and a provider owe each other.
 *
 * - E-wallet jobs: the resident paid LingkodHub, so LingkodHub owes the provider the service price.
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

        $ewalletEarnings = (float) (clone $ewallet)->sum(DB::raw('total_amount - platform_fee'));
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
