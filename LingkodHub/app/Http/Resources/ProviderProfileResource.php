<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProviderProfile */
class ProviderProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $application = $this->latestApplication;

        return [
            'id' => $this->id,
            'businessName' => $this->business_name,
            'formerName' => $this->formerName(),
            'businessPhone' => $this->business_phone,
            'address' => $this->address,
            'barangay' => $this->barangay?->name,
            'postalCode' => $this->postal_code,
            'owner' => $this->whenLoaded('user', fn () => [
                'name' => trim("{$this->user->first_name} {$this->user->last_name}"),
                'email' => $this->user->email,
                'phone' => $this->user->phone,
                'photo' => $this->user->profile_photo ? '/storage/'.$this->user->profile_photo : null,
            ]),
            'memberSince' => $this->created_at?->toIso8601String(),
            'bio' => $this->bio,
            'introduction' => $this->introduction,
            'logo' => $this->logo ? '/storage/'.$this->logo : null,
            'experienceYears' => $this->experience_years,
            'averageRating' => (float) $this->average_rating,
            'totalReviews' => $this->total_reviews,
            'isVerified' => $this->is_verified,
            'verificationStatus' => $this->verification_status,
            'application' => $application ? [
                'status' => $application->application_status,
                'submittedAt' => $application->submitted_at?->toIso8601String(),
                'reviewedAt' => $application->reviewed_at?->toIso8601String(),
                'remarks' => $application->remarks,
            ] : null,
            'services' => $this->providerServices->map(fn ($ps) => [
                'id' => $ps->id,
                'serviceId' => $ps->service_id,
                'name' => $ps->service->name,
                'price' => (float) $ps->price,
                ...$ps->service->pricingData(),
                'isAvailable' => $ps->is_available,
            ])->values(),
            'serviceAreas' => $this->serviceAreas->pluck('name')->values(),
        ];
    }
}
