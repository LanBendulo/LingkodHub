<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A provider as an administrator sees it. The list view uses the summary fields;
 * the detail view (when governmentIds etc. are loaded) adds the application documents.
 *
 * @mixin \App\Models\ProviderProfile
 */
class AdminProviderResource extends JsonResource
{
    /** How long links to private ID images stay valid. */
    private const DOCUMENT_LINK_MINUTES = 10;

    public function toArray(Request $request): array
    {
        $application = $this->latestApplication;
        $owner = $this->user;

        return [
            'id' => $this->id,
            'businessName' => $this->business_name,
            'owner' => [
                'id' => $owner->id,
                'name' => trim("{$owner->first_name} {$owner->last_name}"),
                'email' => $owner->email,
                'emailVerified' => $owner->hasVerifiedEmail(),
                'phone' => $owner->phone,
                'profilePhoto' => $owner->profile_photo ? '/storage/'.$owner->profile_photo : null,
                'status' => $owner->status,
            ],
            'logo' => $this->logo ? '/storage/'.$this->logo : null,
            'barangay' => $this->barangay?->name,
            'verificationStatus' => $this->verification_status,
            'isVerified' => $this->is_verified,
            'averageRating' => (float) $this->average_rating,
            'totalReviews' => $this->total_reviews,
            'services' => $this->providerServices->map(fn ($ps) => [
                'id' => $ps->id,
                'name' => $ps->service->name,
                'category' => $ps->service->category?->name,
                'price' => (float) $ps->price,
                ...$ps->service->pricingData(),
                'basePrice' => (float) $ps->service->base_price,
                'minPrice' => (float) $ps->service->min_price,
                'maxPrice' => (float) $ps->service->max_price,
            ])->values(),
            'application' => $application ? [
                'status' => $application->application_status,
                'submittedAt' => $application->submitted_at?->toIso8601String(),
                'reviewedAt' => $application->reviewed_at?->toIso8601String(),
                'reviewedBy' => $application->reviewer
                    ? trim("{$application->reviewer->first_name} {$application->reviewer->last_name}")
                    : null,
                'remarks' => $application->remarks,
            ] : null,
            // The automatic check of the newest ID (null until it has run).
            'idCheck' => $this->whenLoaded('latestGovernmentId', fn () => $this->latestGovernmentId?->checked_at ? [
                'risk' => $this->latestGovernmentId->check_risk,
                'checkedAt' => $this->latestGovernmentId->checked_at->toIso8601String(),
            ] : null),

            // Detail view only
            $this->mergeWhen($this->relationLoaded('governmentIds'), fn () => [
                'businessPhone' => $this->business_phone,
                'address' => $this->address,
                'postalCode' => $this->postal_code,
                'bio' => $this->bio,
                'introduction' => $this->introduction,
                'experienceYears' => $this->experience_years,
                'serviceAreas' => $this->serviceAreas->pluck('name')->values(),
                'lateCancellations' => $this->lateCancellationCount(),
                'governmentIds' => $this->governmentIds->map(fn ($id) => [
                    'id' => $id->id,
                    'type' => $id->id_type,
                    'reviewStatus' => $id->review_status,
                    'frontUrl' => $this->privateFileUrl($id->front_image),
                    'backUrl' => $this->privateFileUrl($id->back_image),
                    'check' => $id->checked_at ? [
                        'risk' => $id->check_risk,
                        'summary' => $id->check_result['summary'] ?? null,
                        'findings' => $id->check_result['findings'] ?? [],
                        'ai' => $id->check_result['ai'] ?? null,
                        'checkedAt' => $id->checked_at->toIso8601String(),
                    ] : null,
                ])->values(),
                'idCheckConsentAt' => $this->id_check_consent_at?->toIso8601String(),
                'selfies' => $this->faceVerifications->map(fn ($face) => [
                    'id' => $face->id,
                    'result' => $face->verification_result,
                    'url' => $this->privateFileUrl($face->selfie_image),
                ])->values(),
                'createdAt' => $this->created_at?->toIso8601String(),
            ]),
        ];
    }

    /**
     * Short-lived signed link to a file on the private disk, as a relative URL
     * (so it is requested through the same site as the frontend).
     */
    private function privateFileUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $url = Storage::disk('local')->temporaryUrl($path, now()->addMinutes(self::DOCUMENT_LINK_MINUTES));
        $parts = parse_url($url);

        return $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
