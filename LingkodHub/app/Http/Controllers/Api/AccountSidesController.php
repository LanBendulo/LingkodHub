<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BecomeProviderRequest;
use App\Http\Resources\UserResource;
use App\Models\Barangay;
use App\Services\ProviderApplications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * One account, two sides (like a shopper who also sells): a resident can apply to become a provider, and a
 * provider can add a resident side to book other providers. See User::hasSide().
 */
class AccountSidesController extends Controller
{
    /** A resident applies to offer services: reviewed by an admin like any new provider. */
    public function provider(BecomeProviderRequest $request, ProviderApplications $applications): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasSide('provider'), 409, 'You already have a provider side. Switch to it from the menu.');

        $applications->submit($request, $request->validated(), fn () => $user);

        return response()->json([
            'message' => 'Application submitted. An admin will review it; you can keep booking services meanwhile.',
            'user' => new UserResource($user->fresh()),
        ], 201);
    }

    /** A provider adds a resident side (their home address) to book services from other providers. */
    public function resident(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasSide('resident'), 409, 'You can already book services. Switch to it from the menu.');

        $data = $request->validate([
            'house_no' => ['required', 'string', 'max:50'],
            'street' => ['required', 'string', 'max:150'],
            'barangay' => ['required', 'string', Rule::exists('barangays', 'name')],
            'postal_code' => ['required', 'digits:4'],
        ], [
            'house_no.required' => 'Enter your house or unit number.',
            'street.required' => 'Enter your street.',
            'barangay.required' => 'Choose your barangay.',
            'barangay.exists' => 'Please select a barangay from the list.',
            'postal_code.digits' => 'Enter a 4-digit postal code.',
        ]);

        DB::transaction(function () use ($user, $data) {
            $user->lockForUpdate()->find($user->id);
            abort_if($user->residentProfile()->exists(), 409, 'You can already book services. Switch to it from the menu.');
            $user->residentProfile()->create([
                'barangay_id' => Barangay::where('name', $data['barangay'])->value('id'),
                'house_no' => trim($data['house_no']),
                'street' => trim($data['street']),
                'city' => 'Davao City',
                'province' => 'Davao del Sur',
                'postal_code' => $data['postal_code'],
            ]);
        });

        return response()->json([
            'message' => 'Done. You can now book services from other providers.',
            'user' => new UserResource($user->fresh()),
        ], 201);
    }
}
