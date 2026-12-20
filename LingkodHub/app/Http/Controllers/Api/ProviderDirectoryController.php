<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProviderListingResource;
use App\Http\Resources\ProviderPublicProfileResource;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderRequest;
use App\Models\ProviderService;
use App\Models\Review;
use App\Services\BookingSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * The provider directory residents browse. Only "listed" providers appear:
 * approved, with an active account and at least one bookable service.
 * Contact details, addresses and documents are never included.
 */
class ProviderDirectoryController extends Controller
{
    public const SORTS = ['rating', 'reviews', 'price-low', 'price-high', 'newest', 'name'];

    private const PER_PAGE = 12;

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],          // category slug
            'service' => ['nullable', 'integer'],                     // service id
            'barangay' => ['nullable', 'integer'],                    // barangay id (service area)
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => array_filter(['nullable', 'numeric', 'min:0', $request->filled('min_price') ? 'gte:min_price' : null]),
            'min_rating' => ['nullable', 'numeric', 'between:1,5'],
            'sort' => ['nullable', 'in:'.implode(',', self::SORTS)],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        // Only services with a set price have a price to compare: for an inspection-then-quote service the
        // provider's price is the inspection fee, not the price of the job.
        $priced = fn ($query) => $query->whereHas('service', fn ($q) => $q->whereNull('inspection_min_price'));

        // Which of a provider's services count for this search (also used for the "starting at" price).
        $matchingServices = function ($query) use ($filters, $priced) {
            if (! empty($filters['category'])) {
                $query->whereHas('service.category', fn ($q) => $q->where('slug', $filters['category']));
            }
            if (! empty($filters['service'])) {
                $query->where('provider_services.service_id', $filters['service']);
            }
            if (isset($filters['min_price']) || isset($filters['max_price'])) {
                $priced($query);
            }
            if (isset($filters['min_price'])) {
                $query->where('provider_services.price', '>=', $filters['min_price']);
            }
            if (isset($filters['max_price'])) {
                $query->where('provider_services.price', '<=', $filters['max_price']);
            }
        };

        $query = ProviderProfile::query()
            ->listed()
            // Your own business isn't in your search results (you can't book yourself).
            ->where('user_id', '!=', $request->user()->id)
            ->whereHas('bookableServices', $matchingServices)
            ->with(['user', 'barangay', 'bookableServices.service.category'])
            // Null when every matching service is quoted after an inspection.
            ->withMin(['bookableServices as starting_price' => fn ($q) => $priced(tap($q, $matchingServices))], 'price')
            ->withCount(['bookings as completed_jobs' => fn ($q) => $q->where('bookings.status', 'completed')]);

        if (! empty($filters['q'])) {
            $this->applySearch($query, mb_strtolower(trim($filters['q'])));
        }
        if (! empty($filters['barangay'])) {
            $query->whereHas('serviceAreas', fn ($q) => $q->where('barangays.id', $filters['barangay']));
        }
        if (! empty($filters['min_rating'])) {
            $query->where('average_rating', '>=', $filters['min_rating']);
        }

        match ($filters['sort'] ?? 'rating') {
            'reviews' => $query->orderByDesc('total_reviews')->orderByDesc('average_rating'),
            'price-low' => $query->orderBy('starting_price'),
            'price-high' => $query->orderByDesc('starting_price'),
            'newest' => $query->orderByDesc('provider_profiles.created_at'),
            'name' => $query->orderBy('business_name'),
            default => $query->orderByDesc('average_rating')->orderByDesc('total_reviews'),
        };
        $query->orderBy('provider_profiles.id'); // stable order between pages

        return ProviderListingResource::collection(
            $query->paginate($filters['per_page'] ?? self::PER_PAGE)->withQueryString()
        )->additional(['summary' => $this->summary()]);
    }

    /**
     * Start times on ?date=YYYY-MM-DD and whether each is free, for the booking and reschedule forms.
     * The job's length comes from ?service= (one of this provider's services) and ?quantity=, or from
     * ?booking= (a booking with this provider), whose own time is also kept free (for moving it).
     */
    public function slots(Request $request, int $provider, BookingSchedule $schedule): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'booking' => ['nullable', 'integer'],
            'service' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $profile = ProviderProfile::query()->listed()->findOrFail($provider);

        $booking = isset($data['booking']) ? Booking::query()->forProvider($profile->id)->find($data['booking']) : null;
        $offered = isset($data['service'])
            ? $profile->providerServices()->with('service')->find($data['service'])
            : null;
        $minutes = $booking?->duration_minutes
            ?? $offered?->jobMinutes(min((int) ($data['quantity'] ?? 1), $offered->service->pricingData()['maxQuantity']))
            ?? 60;

        return response()->json(['data' => $schedule->slots($profile, $data['date'], $booking?->id, $minutes)]);
    }

    public function show(Request $request, int $provider): ProviderPublicProfileResource
    {
        $profile = ProviderProfile::query()
            ->listed()
            ->with([
                'user', 'barangay', 'serviceAreas',
                'bookableServices.service.category',
                'availability' => fn ($q) => $q->where('is_available', true)->orderBy('day_of_week')->orderBy('start_time'),
                'daysOff' => fn ($q) => $q->upcoming(),
            ])
            ->withCount(['bookings as completed_jobs' => fn ($q) => $q->where('bookings.status', 'completed')])
            ->withExists([
                'governmentIds as identity_verified' => fn ($q) => $q->where('review_status', 'approved'),
                'faceVerifications as face_verified' => fn ($q) => $q->where('verification_result', 'passed'),
            ])
            ->findOrFail($provider);

        $serviceIds = $profile->bookableServices->pluck('service_id');

        // What listed providers usually charge for each of these services.
        $profile->setAttribute('market_prices', ProviderService::query()
            ->whereIn('service_id', $serviceIds)
            ->where('is_available', true)
            ->whereHas('provider', fn ($q) => $q->listed())
            ->groupBy('service_id')
            ->selectRaw('service_id, avg(price) as average_price')
            ->pluck('average_price', 'service_id'));

        $reviews = Review::query()->forProvider($profile->id);
        $profile->setAttribute('rating_breakdown', (clone $reviews)
            ->groupBy('rating')->selectRaw('rating, count(*) as total')->pluck('total', 'rating'));
        $profile->setAttribute('recent_reviews', $reviews
            ->with(['resident.user', 'booking.providerService.service'])
            ->latest()->limit(5)->get());

        $profile->setAttribute('message_booking_id', $this->openConversationWith($request, $profile));

        return new ProviderPublicProfileResource($profile);
    }

    /** The resident's latest booking with this provider whose chat is still open (for "Send Message"), or null. */
    private function openConversationWith(Request $request, ProviderProfile $profile): ?int
    {
        $residentId = $request->user()->residentProfile?->id;
        if (! $residentId) {
            return null;
        }

        $booking = Booking::query()->forProvider($profile->id)
            ->where('resident_id', $residentId)
            ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_DECLINED])
            ->latest('id')
            ->first();

        return $booking && $booking->messagingClosedReason() === null ? $booking->id : null;
    }

    private function applySearch(Builder $query, string $term): void
    {
        $like = "%{$term}%";

        $query->where(function ($q) use ($like) {
            $q->whereRaw('lower(business_name) like ?', [$like])
                // A recently renamed business can still be found by its old name.
                ->orWhere(fn ($old) => $old->whereRaw('lower(previous_business_name) like ?', [$like])
                    ->where('business_name_changed_at', '>', now()->subDays(ProviderRequest::FORMERLY_DAYS)))
                ->orWhereHas('user', fn ($u) => $u->whereRaw("lower(first_name || ' ' || last_name) like ?", [$like]))
                ->orWhereHas('bookableServices.service', fn ($s) => $s->whereRaw('lower(name) like ?', [$like])
                    ->orWhereHas('category', fn ($c) => $c->whereRaw('lower(name) like ?', [$like])));
        });
    }

    /** Figures about the whole directory (not the current search). */
    private function summary(): array
    {
        $listed = ProviderProfile::query()->listed();

        return [
            'totalProviders' => (clone $listed)->count(),
            'averageRating' => round((float) (clone $listed)->where('total_reviews', '>', 0)->avg('average_rating'), 2),
            'barangaysCovered' => DB::table('provider_service_areas')
                ->whereIn('provider_id', (clone $listed)->select('id'))
                ->distinct()->count('barangay_id'),
        ];
    }
}
