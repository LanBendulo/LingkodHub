<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProviderProfile;
use App\Models\ProviderSettlement;
use App\Notifications\PaymentNotification;
use App\Notifications\SettlementNotification;
use App\Services\ProviderBalance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admins: what each provider is owed (or owes), and recording payouts and remittances. */
class SettlementController extends Controller
{
    public function index(): JsonResponse
    {
        $providers = ProviderProfile::query()
            ->where('verification_status', 'approved')
            ->with('user:id,first_name,last_name')
            ->orderBy('business_name')
            ->get()
            ->map(fn (ProviderProfile $provider) => [
                'id' => $provider->id,
                'businessName' => $provider->business_name,
                'ownerName' => trim($provider->user?->first_name.' '.$provider->user?->last_name),
                ...ProviderBalance::for($provider),
            ])
            ->values();

        $recent = ProviderSettlement::query()->with(['provider:id,business_name', 'recordedBy:id,first_name,last_name'])
            ->latest('id')->limit(20)->get()->map(fn ($s) => $this->settlementData($s));

        return response()->json(['data' => [
            'providers' => $providers,
            'recent' => $recent,
            'totals' => [
                'owedToProviders' => round($providers->where('balance', '>', 0)->sum('balance'), 2),
                'owedByProviders' => round(-$providers->where('balance', '<', 0)->sum('balance'), 2),
            ],
        ]]);
    }

    public function store(Request $request, ProviderProfile $provider): JsonResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in([ProviderSettlement::PAYOUT, ProviderSettlement::REMITTANCE])],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'method' => ['required', Rule::in(ProviderSettlement::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $settlement = DB::transaction(function () use ($request, $provider, $data) {
            ProviderProfile::query()->lockForUpdate()->findOrFail($provider->id); // one settlement at a time per provider

            $balance = ProviderBalance::for($provider)['balance'];
            $amount = round((float) $data['amount'], 2);
            $payout = $data['direction'] === ProviderSettlement::PAYOUT;
            $max = $payout ? $balance : -$balance;
            if ($amount > $max) {
                throw ValidationException::withMessages(['amount' => $max > 0
                    ? 'This is more than '.($payout ? 'LingkodHub owes the provider' : 'the provider owes').' ('.PaymentNotification::peso($max).').'
                    : ($payout ? 'LingkodHub does not owe this provider anything right now.' : 'This provider does not owe any fees right now.')]);
            }

            return ProviderSettlement::create([...$data, 'amount' => $amount, 'provider_id' => $provider->id, 'recorded_by' => $request->user()->id]);
        });

        $provider->user?->notify(new SettlementNotification($settlement));

        return response()->json([
            'data' => $this->settlementData($settlement->load(['provider:id,business_name', 'recordedBy:id,first_name,last_name'])),
            'balance' => ProviderBalance::for($provider),
            'message' => $settlement->direction === ProviderSettlement::PAYOUT ? 'Payout recorded.' : 'Remittance recorded.',
        ], 201);
    }

    public static function settlementData(ProviderSettlement $s): array
    {
        return [
            'id' => $s->id,
            'direction' => $s->direction,
            'amount' => (float) $s->amount,
            'method' => $s->method,
            'reference' => $s->reference,
            'notes' => $s->notes,
            'provider' => $s->relationLoaded('provider') ? ['id' => $s->provider?->id, 'businessName' => $s->provider?->business_name] : null,
            'recordedBy' => $s->relationLoaded('recordedBy') && $s->recordedBy ? trim($s->recordedBy->first_name.' '.$s->recordedBy->last_name) : null,
            'createdAt' => $s->created_at?->toIso8601String(),
        ];
    }
}
