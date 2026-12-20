<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterProviderRequest;
use App\Models\User;
use App\Services\ProviderApplications;
use Illuminate\Http\JsonResponse;

class RegisterProviderController extends Controller
{
    /**
     * Create a provider account and its application (see ProviderApplications).
     * The provider can log in afterwards, but stays unverified until an admin approves them.
     */
    public function __invoke(RegisterProviderRequest $request, ProviderApplications $applications): JsonResponse
    {
        $data = $request->validated();

        $provider = $applications->submit($request, $data, fn (array $paths) => User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'],
            'profile_photo' => $paths['profile_photo'],
            'role' => 'provider',
            'status' => 'active', // can log in; verification is tracked on the provider profile
        ]));

        return response()->json([
            'message' => 'Application submitted. An administrator will review it before you can receive bookings.',
            'email' => $provider->user->email,
            'verificationStatus' => 'pending',
        ], 201);
    }
}
