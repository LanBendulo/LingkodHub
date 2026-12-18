<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Api\Admin\SettlementController;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderSettlement;
use App\Services\ProviderBalance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Provider: what they've earned, what LingkodHub owes them (or they owe), and their payouts. */
class EarningsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $provider = $request->user()->providerProfile;
        abort_unless($provider, 403, 'Provider profile not found.');

        $jobs = Booking::query()->forProvider($provider->id)
            ->whereIn('status', Booking::STARTED_STATUSES)
            ->with(['providerService.service', 'resident.user', 'payment', 'refunds'])
            ->orderByDesc('booking_date')->orderByDesc('id')
            ->limit(50)->get()
            ->map(function (Booking $booking) {
                $payment = $booking->payment;
                $fee = (float) $booking->platform_fee;
                $total = (float) $booking->total_amount;

                return [
                    'bookingId' => $booking->id,
                    'reference' => $booking->reference(),
                    'status' => $booking->status,
                    'date' => $booking->booking_date->format('Y-m-d'),
                    'service' => $booking->providerService->service->name,
                    'resident' => trim($booking->resident->user->first_name.' '.mb_substr($booking->resident->user->last_name, 0, 1).'.'),
                    'servicePrice' => round($total - $fee, 2),
                    'platformFee' => $fee,
                    'totalAmount' => $total,
                    'method' => $payment?->payment_method,
                    'methodLabel' => $payment?->methodLabel(),
                    'paymentStage' => $payment?->stage($booking),
                    'paidAt' => $payment?->paid_at?->toIso8601String(),
                    // Partial refunds, taken from the provider's share.
                    'refunded' => round((float) $booking->refunds->sum('amount'), 2),
                ];
            });

        $settlements = ProviderSettlement::query()->where('provider_id', $provider->id)
            ->latest('id')->limit(50)->get()->map(fn ($s) => SettlementController::settlementData($s));

        return response()->json(['data' => [
            'balance' => ProviderBalance::for($provider),
            'jobs' => $jobs,
            'settlements' => $settlements,
            'pendingEwallet' => Payment::query()->forVerification()
                ->whereHas('booking', fn ($q) => $q->forProvider($provider->id))->count(),
        ]]);
    }
}
