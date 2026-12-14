<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProviderProfileResource;
use Illuminate\Http\Request;

class ProviderProfileController extends Controller
{
    /** The logged-in provider's own profile, including where their application stands. */
    public function show(Request $request): ProviderProfileResource
    {
        $provider = $request->user()->providerProfile()
            ->with(['barangay', 'latestApplication', 'providerServices.service', 'serviceAreas'])
            ->firstOrFail();

        return new ProviderProfileResource($provider);
    }
}
