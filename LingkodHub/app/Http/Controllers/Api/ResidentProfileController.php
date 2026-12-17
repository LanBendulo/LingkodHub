<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Barangay;
use App\Models\Booking;
use App\Models\ResidentProfile;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** A resident's own account details and home address. Email and password are changed through AccountController. */
class ResidentProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request);
    }

    public function update(Request $request): JsonResponse
    {
        $request->merge([
            'phone' => is_string($request->phone) ? preg_replace('/\s+/', '', $request->phone) : $request->phone,
        ]);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^(\+63|0)[0-9]{10}$/'],
            'house_no' => ['required', 'string', 'max:50'],
            'street' => ['required', 'string', 'max:150'],
            'barangay' => ['required', 'string', Rule::exists('barangays', 'name')],
            'postal_code' => ['required', 'digits:4'],
        ], [
            'phone.regex' => 'Please enter a valid Philippine phone number (e.g. 09171234567).',
            'barangay.exists' => 'Please choose a barangay from the list.',
        ]);

        $user = $request->user();
        $profile = $this->profile($request);
        DB::transaction(function () use ($user, $profile, $data) {
            $user->update([
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'phone' => $data['phone'],
            ]);
            $profile->update([
                'house_no' => trim($data['house_no']),
                'street' => trim($data['street']),
                'barangay_id' => Barangay::where('name', $data['barangay'])->value('id'),
                'postal_code' => $data['postal_code'],
            ]);
        });

        return $this->respond($request, 'Profile saved. New bookings will use this address unless you change it there.');
    }

    /** Profile photo, shown to providers on the resident's bookings (public disk, like at registration). */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']], [
            'photo.required' => 'Choose an image.',
            'photo.max' => 'The photo must be 5 MB or smaller.',
            'photo.image' => 'The photo must be an image (JPG, PNG or WebP).',
            'photo.mimes' => 'The photo must be an image (JPG, PNG or WebP).',
        ]);
        $user = $request->user();
        $old = $user->profile_photo;
        $user->update(['profile_photo' => $request->file('photo')->store('profile-photos', 'public')]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return $this->respond($request, 'Photo updated.');
    }

    public function deletePhoto(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->profile_photo) {
            Storage::disk('public')->delete($user->profile_photo);
            $user->update(['profile_photo' => null]);
        }

        return $this->respond($request, 'Photo removed.');
    }

    private function profile(Request $request): ResidentProfile
    {
        $profile = $request->user()->residentProfile;
        abort_unless($profile, 403, 'Resident profile not found.');

        return $profile;
    }

    /** The profile, plus the user as /me returns it so the page can refresh the name and photo shown everywhere. */
    private function respond(Request $request, ?string $message = null): JsonResponse
    {
        $user = $request->user()->fresh();
        $profile = $this->profile($request)->fresh('barangay');
        $bookings = Booking::where('resident_id', $profile->id);

        return response()->json(array_filter([
            'data' => [
                'firstName' => $user->first_name,
                'lastName' => $user->last_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'profilePhoto' => $user->profile_photo ? '/storage/'.$user->profile_photo : null,
                'houseNo' => $profile->house_no,
                'street' => $profile->street,
                'barangay' => $profile->barangay?->name,
                'postalCode' => $profile->postal_code,
                'city' => $profile->city,
                'memberSince' => $user->created_at?->toIso8601String(),
                'stats' => [
                    'bookings' => (clone $bookings)->count(),
                    'completed' => (clone $bookings)->where('status', Booking::STATUS_COMPLETED)->count(),
                    'reviews' => Review::where('resident_id', $profile->id)->count(),
                    'lateCancellations' => $profile->lateCancellationCount(),
                ],
            ],
            'user' => new UserResource($user),
            'message' => $message,
        ], fn ($value) => $value !== null));
    }
}
