<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Http\Resources\BookingResource;
use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Shared booking list for residents, providers and admins.
 * Filters: ?status=pending (or several: status=cancelled,declined), ?q=text, ?from=/?to=YYYY-MM-DD (booking date),
 * ?sort=newest|oldest|date|price-high|price-low.
 * meta.counts has the number of bookings per status and meta.completedValue the value of completed ones (both ignoring filters).
 */
trait ListsBookings
{
    protected const LIST_RELATIONS = [
        'providerService.service.category', 'providerService.provider.user', 'resident.user', 'barangay', 'payment', 'extraPayments', 'priceAdjustments', 'reschedules', 'review',
    ];

    protected const ALL_STATUSES = Booking::ALL_STATUSES;

    protected function listBookings(Request $request, Builder $scope): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'date', 'price-high', 'price-low'])],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $statuses = array_values(array_intersect(
            explode(',', $filters['status'] ?? ''), self::ALL_STATUSES
        ));

        $counts = (clone $scope)->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');
        $completedValue = (float) (clone $scope)->where('status', Booking::STATUS_COMPLETED)->sum('total_amount');

        $query = (clone $scope)->with(self::LIST_RELATIONS)
            ->when($statuses, fn (Builder $q) => $q->whereIn('status', $statuses))
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $this->searchBookings($q, mb_strtolower(trim($term))))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->whereDate('booking_date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->whereDate('booking_date', '<=', $to));

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('created_at'),
            'date' => $query->orderBy('booking_date')->orderBy('booking_time'),
            'price-high' => $query->orderByDesc('total_amount'),
            'price-low' => $query->orderBy('total_amount'),
            default => $query->orderByDesc('created_at'),
        };
        $query->orderByDesc('id');

        return BookingResource::collection($query->paginate($filters['per_page'] ?? 20)->withQueryString())
            ->additional(['meta' => ['counts' => collect(self::ALL_STATUSES)
                ->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)])
                ->put('all', (int) $counts->sum()),
                // Total value of completed bookings (ignoring filters): earnings for a provider, spend for a resident.
                'completedValue' => round($completedValue, 2),
            ]]);
    }

    /** Matches a booking reference (BK-000012), service, business or resident name. */
    private function searchBookings(Builder $query, string $term): void
    {
        $like = "%{$term}%";
        $reference = preg_match('/^(bk-?)?0*(\d+)$/', $term, $m) ? (int) $m[2] : null;

        $query->where(function (Builder $q) use ($like, $reference) {
            if ($reference) {
                $q->orWhere('bookings.id', $reference);
            }
            $q->orWhereHas('providerService.service', fn ($s) => $s->whereRaw('lower(name) like ?', [$like]))
                ->orWhereHas('providerService.provider', fn ($p) => $p->whereRaw('lower(business_name) like ?', [$like]))
                ->orWhereHas('resident.user', fn ($u) => $u->whereRaw("lower(first_name || ' ' || last_name) like ?", [$like]));
        });
    }

    protected function bookingDetail(Booking $booking): BookingResource
    {
        return new BookingResource($booking->load([...self::LIST_RELATIONS, 'images', 'history.changedBy', 'dispute', 'refunds']));
    }
}
