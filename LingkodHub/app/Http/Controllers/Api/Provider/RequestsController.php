<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Models\ProviderProfile;
use App\Models\ProviderRequest;
use App\Models\ServiceCategory;
use App\Services\ProviderRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A provider's requests to LingkodHub: a new business name, or a service that isn't in the catalogue. */
class RequestsController extends Controller
{
    public function __construct(private ProviderRequests $requests) {}

    /** The provider's requests (newest first) and what they can ask for right now. */
    public function index(Request $request): JsonResponse
    {
        return response()->json($this->payload($this->provider($request)));
    }

    public function storeName(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'name.required' => 'Enter the new business name.',
            'name.min' => 'The business name must be at least 3 characters.',
        ]);
        $provider = $this->provider($request);
        $this->requests->askForName($provider, $data['name'], $this->clean($data['reason'] ?? null));

        return response()->json([
            ...$this->payload($provider->fresh()),
            'message' => 'Request sent. Residents keep seeing your current name until LingkodHub approves the change.',
        ], 201);
    }

    public function storeService(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('service_categories', 'id')],
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'description' => ['required', 'string', 'min:20', 'max:1000'],
            'pricing' => ['required', Rule::in(ProviderRequest::PRICING_TYPES)],
            'price_unit' => ['nullable', 'required_if:pricing,unit', 'string', 'max:30', 'regex:/^[\pL ]+$/u'],
            'price' => ['required', 'numeric', 'min:1', 'max:100000'],
            'duration_from' => ['required', 'integer', Rule::in(ProviderRequest::DURATIONS)],
            'duration_to' => ['required', 'integer', Rule::in(ProviderRequest::DURATIONS), 'gte:duration_from'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'category_id.required' => 'Choose a category.',
            'category_id.exists' => 'Choose a category from the list.',
            'name.required' => 'Enter the service name.',
            'description.required' => 'Describe what the service includes.',
            'description.min' => 'Please describe the service in a bit more detail (at least 20 characters).',
            'price_unit.required_if' => 'Say what residents pay for, e.g. "window" or "meter".',
            'price_unit.regex' => 'Use letters only, e.g. "window" or "square meter".',
            'price.required' => 'Enter the price you would charge.',
            'price.min' => 'Enter the price you would charge.',
            'duration_to.gte' => 'The longest time can\'t be shorter than the shortest.',
        ]);
        $provider = $this->provider($request);
        $this->requests->suggestService($provider, $data, $this->clean($data['reason'] ?? null));

        return response()->json([
            ...$this->payload($provider),
            'message' => 'Suggestion sent. If LingkodHub adds it to the catalogue, it will be added to your services too.',
        ], 201);
    }

    public function withdraw(Request $request, ProviderRequest $providerRequest): JsonResponse
    {
        $provider = $this->provider($request);
        abort_unless($providerRequest->provider_id === $provider->id, 404);
        $this->requests->withdraw($providerRequest);

        return response()->json([...$this->payload($provider), 'message' => 'Request withdrawn.']);
    }

    private function payload(ProviderProfile $provider): array
    {
        $all = $provider->requests()->with('service')->latest('id')->limit(50)->get();
        $pendingName = $all->first(fn ($r) => $r->type === ProviderRequest::TYPE_NAME && $r->isPending());
        $waitUntil = $this->requests->nameWaitUntil($provider);
        $openServices = $all->filter(fn ($r) => $r->type === ProviderRequest::TYPE_SERVICE && $r->isPending())->count();

        return [
            'data' => $all->map(fn (ProviderRequest $r) => $r->toData())->values(),
            'meta' => [
                'approved' => $provider->verification_status === 'approved',
                'name' => [
                    'current' => $provider->business_name,
                    'previous' => $provider->previous_business_name,
                    'changedAt' => $provider->business_name_changed_at?->toIso8601String(),
                    'waitUntil' => $waitUntil?->toIso8601String(),
                    'pendingId' => $pendingName?->id,
                    'canAsk' => $provider->verification_status === 'approved' && ! $pendingName && ! $waitUntil,
                    'waitDays' => ProviderRequest::NAME_WAIT_DAYS,
                ],
                'services' => [
                    'open' => $openServices,
                    'max' => ProviderRequest::MAX_OPEN_SERVICES,
                    'canSuggest' => $provider->verification_status === 'approved' && $openServices < ProviderRequest::MAX_OPEN_SERVICES,
                ],
                'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name', 'icon']),
                'durations' => ProviderRequest::DURATIONS,
            ],
        ];
    }

    private function clean(?string $text): ?string
    {
        return $text === null ? null : (trim($text) ?: null);
    }

    private function provider(Request $request): ProviderProfile
    {
        $provider = $request->user()->providerProfile;
        abort_unless($provider, 403, 'Provider profile not found.');

        return $provider;
    }
}
