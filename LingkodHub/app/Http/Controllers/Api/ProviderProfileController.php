<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProviderProfileResource;
use App\Models\Barangay;
use App\Models\ProviderProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProviderProfileController extends Controller
{
    /** The logged-in provider's own profile, including where their application stands. */
    public function show(Request $request): ProviderProfileResource
    {
        return new ProviderProfileResource($this->loaded($request));
    }

    /**
     * Details the provider can change themselves. The business name is not here: admins
     * approved it, so changing it goes through LingkodHub.
     */
    public function update(Request $request): ProviderProfileResource
    {
        $request->merge([
            'business_phone' => is_string($request->business_phone) ? preg_replace('/\s+/', '', $request->business_phone) : $request->business_phone,
        ]);
        $data = $request->validate([
            'business_phone' => ['required', 'regex:/^(\+63|0)[0-9]{10}$/'],
            'bio' => ['required', 'string', 'max:2000'],
            'introduction' => ['required', 'string', 'max:1000'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:80'],
            'address' => ['required', 'string', 'max:255'],
            'barangay' => ['required', 'string', Rule::exists('barangays', 'name')],
            'postal_code' => ['required', 'digits:4'],
        ], [
            'business_phone.regex' => 'Please enter a valid Philippine phone number (e.g. 09171234567).',
            'barangay.exists' => 'Please choose a barangay from the list.',
            'bio.required' => 'Please describe your business.',
            'introduction.required' => 'Please write a short introduction for residents.',
        ]);

        $provider = $this->provider($request);
        $provider->update([
            'business_phone' => $data['business_phone'],
            'bio' => trim($data['bio']),
            'introduction' => trim($data['introduction']),
            'experience_years' => $data['experience_years'],
            'address' => trim($data['address']),
            'barangay_id' => Barangay::where('name', $data['barangay'])->value('id'),
            'postal_code' => $data['postal_code'],
        ]);

        return (new ProviderProfileResource($this->loaded($request)))->additional(['message' => 'Profile saved.']);
    }

    /** Business logo, shown to residents (public disk). Replaces the old one. */
    public function uploadLogo(Request $request): ProviderProfileResource
    {
        $request->validate(['logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']], [
            'logo.required' => 'Choose an image.',
            'logo.max' => 'The logo must be 5 MB or smaller.',
            'logo.image' => 'The logo must be an image (JPG, PNG or WebP).',
            'logo.mimes' => 'The logo must be an image (JPG, PNG or WebP).',
        ]);
        $provider = $this->provider($request);
        $old = $provider->logo;
        $provider->update(['logo' => $request->file('logo')->store('provider-logos', 'public')]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return (new ProviderProfileResource($this->loaded($request)))->additional(['message' => 'Logo updated.']);
    }

    public function deleteLogo(Request $request): ProviderProfileResource
    {
        $provider = $this->provider($request);
        if ($provider->logo) {
            Storage::disk('public')->delete($provider->logo);
            $provider->update(['logo' => null]);
        }

        return (new ProviderProfileResource($this->loaded($request)))->additional(['message' => 'Logo removed.']);
    }

    private function provider(Request $request): ProviderProfile
    {
        $provider = $request->user()->providerProfile;
        abort_unless($provider, 403, 'Provider profile not found.');

        return $provider;
    }

    private function loaded(Request $request): ProviderProfile
    {
        return $request->user()->providerProfile()
            ->with(['user', 'barangay', 'latestApplication', 'providerServices.service', 'serviceAreas'])
            ->firstOrFail();
    }
}
