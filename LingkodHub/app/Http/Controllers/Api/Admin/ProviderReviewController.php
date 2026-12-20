<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminProviderResource;
use App\Models\ActivityLog;
use App\Models\ProviderApplication;
use App\Models\ProviderProfile;
use App\Notifications\ProviderApplicationNotification;
use App\Services\IdChecks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin review of provider applications. All routes are admin-only. */
class ProviderReviewController extends Controller
{
    private const STATUSES = ['pending', 'approved', 'rejected'];

    private const SUMMARY_RELATIONS = [
        'user', 'barangay', 'latestApplication.reviewer', 'providerServices.service.category', 'latestGovernmentId',
    ];

    /**
     * Providers, pending ones first. Optional filters: ?status=pending|approved|rejected, ?search=text
     * (business name, owner name or email). meta.counts has the number of providers per status.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $providers = ProviderProfile::query()
            ->with(self::SUMMARY_RELATIONS)
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('verification_status', $status))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $term = '%'.mb_strtolower($search).'%';
                $q->where(fn (Builder $q) => $q
                    ->whereRaw('LOWER(business_name) LIKE ?', [$term])
                    ->orWhereHas('user', fn (Builder $u) => $u
                        ->whereRaw("LOWER(first_name || ' ' || last_name) LIKE ?", [$term])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$term])));
            })
            ->orderByRaw("CASE verification_status WHEN 'pending' THEN 0 ELSE 1 END")
            ->latest('id')
            ->get();

        $counts = ProviderProfile::query()
            ->selectRaw('verification_status, COUNT(*) AS total')
            ->groupBy('verification_status')
            ->pluck('total', 'verification_status');

        return AdminProviderResource::collection($providers)->additional(['meta' => ['counts' => [
            'all' => (int) $counts->sum(),
            ...collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]),
        ]]]);
    }

    /** One provider's full application, with short-lived links to their ID images and selfie. */
    public function show(ProviderProfile $provider, IdChecks $checks): AdminProviderResource
    {
        return $this->detail($provider, $checks);
    }

    /** Runs the automatic check on the provider's IDs again, e.g. after the AI check was turned on. */
    public function checkIds(Request $request, ProviderProfile $provider, IdChecks $checks): JsonResponse
    {
        abort_unless($provider->governmentIds()->exists(), 422, 'This provider has no ID to check.');
        foreach ($provider->governmentIds as $id) {
            $checks->check($id, withAi: true);
        }
        ActivityLog::record($request, 'provider.id_checked', "ID of provider #{$provider->id} ({$provider->business_name}) checked again.");

        return $this->detail($provider->refresh(), $checks, ['message' => 'ID checked again.'])->response();
    }

    private function detail(ProviderProfile $provider, IdChecks $checks, array $additional = []): AdminProviderResource
    {
        return (new AdminProviderResource(
            $provider->load([...self::SUMMARY_RELATIONS, 'serviceAreas', 'governmentIds', 'faceVerifications'])
        ))->additional([...$additional, 'meta' => ['aiCheckEnabled' => $checks->aiEnabled()]]);
    }

    public function approve(Request $request, ProviderProfile $provider): JsonResponse
    {
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:1000']]);
        // Residents and LingkodHub must be able to reach the business by email.
        abort_unless(
            $provider->user?->hasVerifiedEmail(),
            422,
            "This provider hasn't confirmed their email yet, so they can't be approved. They can send a new link after signing in.",
        );

        return $this->decide($request, $provider, 'approved', $data['remarks'] ?? null);
    }

    public function reject(Request $request, ProviderProfile $provider): JsonResponse
    {
        $data = $request->validate(
            ['remarks' => ['required', 'string', 'max:1000']],
            ['remarks.required' => 'Please tell the provider why their application was rejected.'],
        );

        return $this->decide($request, $provider, 'rejected', $data['remarks']);
    }

    /** Record the decision on the pending application, the profile, its ID and selfie. */
    private function decide(Request $request, ProviderProfile $provider, string $decision, ?string $remarks): JsonResponse
    {
        $approved = $decision === 'approved';

        $result = DB::transaction(function () use ($request, $provider, $decision, $approved, $remarks) {
            // Lock the application so two admins cannot decide on it at the same time.
            $application = ProviderApplication::where('provider_id', $provider->id)
                ->latest('submitted_at')->lockForUpdate()->first();

            if (! $application || $application->application_status !== 'pending') {
                return null;
            }

            $application->update([
                'application_status' => $decision,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'remarks' => $remarks,
            ]);

            $provider->update(['verification_status' => $decision, 'is_verified' => $approved]);
            $provider->governmentIds()->where('review_status', 'pending')->update(['review_status' => $decision]);
            $provider->faceVerifications()->where('verification_result', 'pending')->update([
                'verification_result' => $approved ? 'passed' : 'failed',
                'verified_at' => now(),
            ]);

            ActivityLog::record($request, "provider.{$decision}", "Provider #{$provider->id} ({$provider->business_name}) {$decision}.");

            return true;
        });

        if (! $result) {
            $status = $provider->latestApplication()->value('application_status') ?? 'missing';

            return response()->json([
                'message' => "This application is no longer pending (it is {$status}).",
            ], 409);
        }

        $provider->user?->notify(new ProviderApplicationNotification(
            $provider,
            $approved ? ProviderApplicationNotification::APPROVED : ProviderApplicationNotification::REJECTED,
            $remarks,
        ));

        return (new AdminProviderResource($provider->fresh(self::SUMMARY_RELATIONS)))
            ->additional(['message' => $approved ? 'Provider approved.' : 'Provider rejected.'])
            ->response();
    }
}
