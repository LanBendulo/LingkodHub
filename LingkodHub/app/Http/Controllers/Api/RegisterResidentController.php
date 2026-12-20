<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterResidentRequest;
use App\Http\Resources\UserResource;
use App\Models\Barangay;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Services\EmailVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RegisterResidentController extends Controller
{
    private const CITY = 'Davao City';
    private const PROVINCE = 'Davao del Sur';

    /**
     * Create a resident account and resident profile, then log the new resident in.
     */
    public function __invoke(RegisterResidentRequest $request, EmailVerification $verification): JsonResponse
    {
        $data = $request->validated();

        $photoPath = $request->file('profile_photo')?->store('profile-photos', 'public');

        try {
            $user = DB::transaction(function () use ($data, $photoPath) {
                $user = User::create([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'password' => $data['password'], // hashed by the model cast
                    'profile_photo' => $photoPath,
                    'role' => 'resident',
                    'status' => 'active',
                ]);

                $user->residentProfile()->create([
                    'barangay_id' => Barangay::where('name', $data['barangay'])->value('id'),
                    'house_no' => $data['house_no'],
                    'street' => $data['street'],
                    'city' => self::CITY,
                    'province' => self::PROVINCE,
                    'postal_code' => $data['postal_code'],
                ]);

                return $user;
            });
        } catch (Throwable $e) {
            // Don't leave an orphaned photo behind if the account wasn't created.
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            throw $e;
        }

        $verification->send($user, VerifyEmailNotification::SIGNUP);
        $token = $user->createToken('lingkodhub-web')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ], 201);
    }
}
