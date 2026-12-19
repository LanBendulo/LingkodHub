<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ProviderRequest;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\ProviderRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admins answer provider requests: business name changes and new services for the catalogue. */
class ProviderRequestController extends Controller
{
    private const RELATIONS = ['provider.user', 'decidedBy', 'service'];

    public function __construct(private ProviderRequests $requests) {}

    /**
     * ?status=pending (default, oldest first) or decided (newest first, last 100), ?type=business_name|new_service.
     * meta.counts has the waiting requests per type, for the tabs.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'decided'])],
            'type' => ['nullable', Rule::in(ProviderRequest::TYPES)],
        ]);
        $pending = ($filters['status'] ?? 'pending') === 'pending';

        $rows = ProviderRequest::query()->with(self::RELATIONS)
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($pending,
                fn ($q) => $q->where('status', ProviderRequest::PENDING)->oldest('id'),
                fn ($q) => $q->whereIn('status', [ProviderRequest::APPROVED, ProviderRequest::DECLINED, ProviderRequest::WITHDRAWN])
                    ->latest('decided_at')->latest('id')->limit(100))
            ->get();

        $waiting = ProviderRequest::query()->where('status', ProviderRequest::PENDING)
            ->selectRaw('type, COUNT(*) AS total')->groupBy('type')->pluck('total', 'type');

        return response()->json([
            'data' => $rows->map(fn (ProviderRequest $r) => $r->toData(forAdmin: true))->values(),
            'meta' => [
                'counts' => [
                    ProviderRequest::TYPE_NAME => (int) ($waiting[ProviderRequest::TYPE_NAME] ?? 0),
                    ProviderRequest::TYPE_SERVICE => (int) ($waiting[ProviderRequest::TYPE_SERVICE] ?? 0),
                ],
                'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name', 'icon']),
                'durations' => ProviderRequest::DURATIONS,
            ],
        ]);
    }

    public function approve(Request $request, ProviderRequest $providerRequest): JsonResponse
    {
        $admin = $request->user();

        if ($providerRequest->type === ProviderRequest::TYPE_NAME) {
            $note = $this->note($request, required: false);
            $old = $providerRequest->provider->business_name;
            $this->requests->approveName($providerRequest, $admin, $note);
            ActivityLog::record($request, 'provider-request.approved',
                "Provider #{$providerRequest->provider_id} renamed from \"{$old}\" to \"{$providerRequest->details['requestedName']}\".");

            return $this->answer($providerRequest, "Approved. The provider is now called \"{$providerRequest->details['requestedName']}\".");
        }

        $service = $this->serviceFields($request);
        $note = $this->note($request, required: false);
        [, $price] = $this->requests->approveService($providerRequest, $admin, $service, $note);
        ActivityLog::record($request, 'provider-request.approved',
            "Service \"{$service['name']}\" added to the catalogue (suggested by provider #{$providerRequest->provider_id}).");

        return $this->answer($providerRequest, sprintf('%s added to the catalogue and to the provider\'s services at ₱%s.',
            $service['name'], number_format($price)));
    }

    public function decline(Request $request, ProviderRequest $providerRequest): JsonResponse
    {
        $note = $this->note($request, required: true);
        $this->requests->decline($providerRequest, $request->user(), $note);
        ActivityLog::record($request, 'provider-request.declined',
            "Declined {$providerRequest->title()} from provider #{$providerRequest->provider_id}.");

        return $this->answer($providerRequest, 'Declined. The provider has been told why.');
    }

    private function answer(ProviderRequest $request, string $message): JsonResponse
    {
        return response()->json([
            'data' => $request->fresh(self::RELATIONS)->toData(forAdmin: true),
            'message' => $message,
        ]);
    }

    private function note(Request $request, bool $required): ?string
    {
        $data = $request->validate(
            ['note' => [$required ? 'required' : 'nullable', 'string', 'max:1000']],
            ['note.required' => 'Tell the provider why, so they know what to change.'],
        );
        $note = trim((string) ($data['note'] ?? ''));

        return $note === '' ? null : $note;
    }

    /** The catalogue entry the admin settled on, ready for Service::create. */
    private function serviceFields(Request $request): array
    {
        $d = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('service_categories', 'id')],
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'description' => ['required', 'string', 'min:20', 'max:1000'],
            'pricing' => ['required', Rule::in(ProviderRequest::PRICING_TYPES)],
            'price_unit' => ['nullable', 'required_if:pricing,unit', 'string', 'max:30', 'regex:/^[\pL ]+$/u'],
            'max_quantity' => ['nullable', 'required_if:pricing,unit', 'integer', 'min:1', 'max:50'],
            'min_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'max_price' => ['required', 'numeric', 'gte:min_price', 'max:1000000'],
            'base_price' => ['required', 'numeric', 'gte:min_price', 'lte:max_price'],
            'inspection_min_price' => ['nullable', 'required_if:pricing,quote', 'numeric', 'min:0', 'max:100000'],
            'inspection_max_price' => ['nullable', 'required_if:pricing,quote', 'numeric', 'gte:inspection_min_price', 'max:100000'],
            'duration_from' => ['required', 'integer', Rule::in(ProviderRequest::DURATIONS)],
            'duration_to' => ['required', 'integer', Rule::in(ProviderRequest::DURATIONS), 'gte:duration_from'],
        ], [
            'name.required' => 'Enter the service name.',
            'description.min' => 'Describe the service in at least 20 characters.',
            'price_unit.required_if' => 'Say what residents pay for, e.g. "window".',
            'price_unit.regex' => 'Use letters only, e.g. "window" or "square meter".',
            'max_quantity.required_if' => 'Enter the most a resident can book at once.',
            'max_price.gte' => 'The highest price can\'t be lower than the lowest.',
            'base_price.gte' => 'The typical price must be inside the range.',
            'base_price.lte' => 'The typical price must be inside the range.',
            'inspection_min_price.required_if' => 'Enter the lowest inspection fee.',
            'inspection_max_price.required_if' => 'Enter the highest inspection fee.',
            'inspection_max_price.gte' => 'The highest fee can\'t be lower than the lowest.',
            'duration_to.gte' => 'The longest time can\'t be shorter than the shortest.',
        ]);

        $unit = $d['pricing'] === 'unit';
        $quote = $d['pricing'] === 'quote';

        return [
            'category_id' => (int) $d['category_id'],
            'name' => ProviderRequests::cleanName($d['name']),
            'description' => trim($d['description']),
            'base_price' => round((float) $d['base_price'], 2),
            'min_price' => round((float) $d['min_price'], 2),
            'max_price' => round((float) $d['max_price'], 2),
            'inspection_min_price' => $quote ? round((float) $d['inspection_min_price'], 2) : null,
            'inspection_max_price' => $quote ? round((float) $d['inspection_max_price'], 2) : null,
            'price_unit' => $unit ? mb_strtolower(trim($d['price_unit'])) : null,
            'max_quantity' => $unit ? (int) $d['max_quantity'] : null,
            'estimated_duration' => Service::durationLabel((int) $d['duration_from'], (int) $d['duration_to']),
            'duration_minutes' => (int) $d['duration_to'],
            'is_active' => true,
        ];
    }
}
