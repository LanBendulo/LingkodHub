<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The services a provider offers and their prices. Prices must stay inside each service's
 * typical range; a change applies to new bookings only (booked prices are fixed).
 * Services are switched off rather than deleted, so past bookings keep their service.
 */
class ServicesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->data($this->provider($request))]);
    }

    public function store(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        $data = $request->validate([
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('is_active', true)],
            'price' => ['required', 'numeric'],
            'experience' => ['nullable', 'string', 'max:1000'],
        ], ['service_id.exists' => 'Please choose a service from the list.']);

        abort_if($provider->providerServices()->where('service_id', $data['service_id'])->exists(), 409,
            'You already offer this service. Edit it instead.');
        $service = Service::findOrFail($data['service_id']);
        $this->ensurePriceInRange($service, (float) $data['price']);

        $provider->providerServices()->create([
            'service_id' => $service->id,
            'price' => round((float) $data['price'], 2),
            'experience' => $this->clean($data['experience'] ?? null),
            'is_available' => true,
        ]);

        return response()->json(['data' => $this->data($provider), 'message' => "{$service->name} added. Residents can book it now."], 201);
    }

    public function update(Request $request, ProviderService $providerService): JsonResponse
    {
        $provider = $this->provider($request);
        abort_unless($providerService->provider_id === $provider->id, 404);
        $data = $request->validate([
            'price' => ['sometimes', 'required', 'numeric'],
            'is_available' => ['sometimes', 'boolean'],
            'experience' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        if (array_key_exists('price', $data)) {
            $this->ensurePriceInRange($providerService->service, (float) $data['price']);
            $providerService->price = round((float) $data['price'], 2);
        }
        if (array_key_exists('experience', $data)) {
            $providerService->experience = $this->clean($data['experience']);
        }
        if (array_key_exists('is_available', $data)) {
            $providerService->is_available = $data['is_available'];
        }
        $providerService->save();

        $name = $providerService->service->name;
        $message = match (true) {
            array_key_exists('is_available', $data) && ! $data['is_available'] => "{$name} is hidden. Residents can't book it until you turn it back on.",
            array_key_exists('is_available', $data) => "{$name} is bookable again.",
            default => "{$name} updated. New prices apply to new bookings only.",
        };

        return response()->json(['data' => $this->data($provider), 'message' => $message]);
    }

    private function outOfRange(Service $service, float $price): bool
    {
        [$min, $max] = $service->providerPriceRange();

        return $price < $min - 0.005 || $price > $max + 0.005;
    }

    private function ensurePriceInRange(Service $service, float $price): void
    {
        [$min, $max] = $service->providerPriceRange();
        if ($this->outOfRange($service, $price)) {
            throw ValidationException::withMessages(['price' => sprintf('The %s for %s must be between ₱%s and ₱%s.',
                $service->isQuoteBased() ? 'inspection fee' : 'price', $service->name, number_format($min), number_format($max))]);
        }
    }

    private function data(ProviderProfile $provider): array
    {
        $mine = $provider->providerServices()->with('service.category')
            ->withCount([
                'bookings as completed_jobs' => fn ($q) => $q->where('status', Booking::STATUS_COMPLETED),
                'bookings as open_bookings' => fn ($q) => $q->whereIn('status', [Booking::STATUS_PENDING, ...Booking::BUSY_STATUSES]),
            ])
            ->get()
            ->sortBy(fn ($ps) => $ps->service->name)->values();

        $offered = $mine->pluck('service_id');
        $catalog = Service::query()->with('category')->where('is_active', true)
            ->whereNotIn('id', $offered)->orderBy('name')->get();

        $describe = fn (Service $s) => [
            'name' => $s->name,
            'description' => $s->description,
            'category' => $s->category?->name,
            'categoryIcon' => $s->category?->icon,
            'estimatedDuration' => $s->estimated_duration,
            'minPrice' => (float) $s->min_price,
            'maxPrice' => (float) $s->max_price,
            'basePrice' => (float) $s->base_price,
            ...$s->pricingData(),
            'isActive' => (bool) $s->is_active,
        ];

        return [
            'services' => $mine->map(fn (ProviderService $ps) => [
                'id' => $ps->id,
                'serviceId' => $ps->service_id,
                ...$describe($ps->service),
                'price' => (float) $ps->price,
                // Set before the typical range changed: still bookable, but must be brought inside it on the next change.
                'outOfRange' => $this->outOfRange($ps->service, (float) $ps->price),
                'experience' => $ps->experience,
                'isAvailable' => (bool) $ps->is_available,
                'completedJobs' => $ps->completed_jobs,
                'openBookings' => $ps->open_bookings,
            ])->values(),
            'catalog' => $catalog->map(fn (Service $s) => ['id' => $s->id, ...$describe($s)])->values(),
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
