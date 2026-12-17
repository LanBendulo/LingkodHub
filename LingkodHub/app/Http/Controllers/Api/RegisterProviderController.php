<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterProviderRequest;
use App\Models\Barangay;
use App\Models\User;
use App\Notifications\ProviderApplicationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RegisterProviderController extends Controller
{
    /**
     * Create a provider account with its business profile, services, government ID,
     * selfie, and a pending application for an admin to review.
     *
     * The provider can log in afterwards, but stays unverified until an admin approves them.
     * IDs and selfies go on the private "local" disk; logo and profile photo on the public disk.
     */
    public function __invoke(RegisterProviderRequest $request): JsonResponse
    {
        $data = $request->validated();

        $stored = []; // [disk, path] pairs, removed again if anything fails
        $store = function (string $field, string $folder, string $disk) use ($request, &$stored): ?string {
            $file = $request->file($field);
            if (! $file) {
                return null;
            }
            $path = $file->store($folder, $disk);
            $stored[] = [$disk, $path];

            return $path;
        };

        try {
            $paths = [
                'id_front' => $store('id_front', 'provider-ids', 'local'),
                'id_back' => $store('id_back', 'provider-ids', 'local'),
                'selfie' => $store('selfie', 'provider-selfies', 'local'),
                'logo' => $store('logo', 'provider-logos', 'public'),
                'profile_photo' => $store('profile_photo', 'profile-photos', 'public'),
            ];

            $user = DB::transaction(function () use ($data, $paths) {
                $barangayId = Barangay::where('name', $data['barangay'])->value('id');

                $user = User::create([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'password' => $data['password'],
                    'profile_photo' => $paths['profile_photo'],
                    'role' => 'provider',
                    'status' => 'active', // can log in; verification is tracked on the provider profile
                ]);

                $provider = $user->providerProfile()->create([
                    'business_name' => $data['business_name'],
                    'business_phone' => $data['business_phone'],
                    'barangay_id' => $barangayId,
                    'address' => trim("{$data['house_no']} {$data['street']}"),
                    'postal_code' => $data['postal_code'],
                    'bio' => $data['business_description'],
                    'introduction' => $data['introduction'],
                    'logo' => $paths['logo'],
                    'experience_years' => $data['experience_years'],
                    'is_verified' => false,
                    'verification_status' => 'pending',
                ]);

                foreach ($data['services'] as $service) {
                    $provider->providerServices()->create([
                        'service_id' => $service['service_id'],
                        'price' => $service['price'],
                        'is_available' => true,
                    ]);
                }

                // The registration form has no service-area picker yet:
                // start with the provider's own barangay.
                $provider->serviceAreas()->attach($barangayId);

                $provider->governmentIds()->create([
                    'id_type' => $data['id_type'],
                    'front_image' => $paths['id_front'],
                    'back_image' => $paths['id_back'],
                    'review_status' => 'pending',
                ]);

                // No automatic face matching: the admin compares the selfie with the ID by eye.
                $provider->faceVerifications()->create([
                    'selfie_image' => $paths['selfie'],
                    'verification_result' => 'pending',
                ]);

                $provider->applications()->create([
                    'application_status' => 'pending',
                    'submitted_at' => now(),
                ]);

                return $user;
            });
        } catch (Throwable $e) {
            foreach ($stored as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }
            throw $e;
        }

        ProviderApplicationNotification::toAdmins($user->providerProfile);

        return response()->json([
            'message' => 'Application submitted. An administrator will review it before you can receive bookings.',
            'email' => $user->email,
            'verificationStatus' => 'pending',
        ], 201);
    }
}
