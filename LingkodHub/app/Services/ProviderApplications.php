<?php

namespace App\Services;

use App\Models\Barangay;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Notifications\ProviderApplicationNotification;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A provider application: the business profile, services and prices, government ID, selfie and a pending
 * application for an admin to review. Used when someone signs up as a provider, and when someone who already has a
 * resident account adds a provider side (like a shopper opening a shop). Admins are told either way.
 *
 * IDs and selfies go on the private "local" disk; logo and profile photo on the public disk. Files are removed
 * again if anything fails.
 */
class ProviderApplications
{
    /**
     * @param  Closure(array $paths): User  $owner  returns the account the provider side belongs to (it may create
     *                                              it), inside the same transaction; gets the stored file paths
     */
    public function submit(Request $request, array $data, Closure $owner): ProviderProfile
    {
        $stored = []; // [disk, path] pairs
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

            $provider = DB::transaction(function () use ($data, $paths, $owner) {
                $user = $owner($paths);
                $user->lockForUpdate()->find($user->id); // one application at a time per account
                abort_if($user->providerProfile()->exists(), 409, 'This account already has a provider side.');
                $barangayId = Barangay::where('name', $data['barangay'])->value('id');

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
                    'id_check_consent_at' => now(), // the form requires the agreement (id_check_consent)
                ]);

                foreach ($data['services'] as $service) {
                    $provider->providerServices()->create([
                        'service_id' => $service['service_id'],
                        'price' => $service['price'],
                        'is_available' => true,
                    ]);
                }

                // The application has no service-area picker yet: start with the provider's own barangay.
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

                return $provider;
            });
        } catch (Throwable $e) {
            foreach ($stored as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }
            throw $e;
        }

        ProviderApplicationNotification::toAdmins($provider);

        return $provider;
    }
}
