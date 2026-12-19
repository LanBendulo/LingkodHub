<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\Message;
use App\Notifications\PaymentNotification;
use App\Services\BookingCompletion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Problems residents reported (instead of confirming a job, or within a few days after it was completed),
 * with the provider's answer, for admins to resolve.
 */
class DisputeController extends Controller
{
    private const RELATIONS = [
        'booking.providerService.service', 'booking.providerService.provider.user', 'booking.resident.user', 'booking.payment',
        'booking.extraPayments', 'booking.refunds', 'booking.images', 'resolver',
    ];

    /** ?tab=open (oldest first, default) or resolved (newest first), ?q= booking reference or name. */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['open', 'resolved'])],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);
        $tab = $filters['tab'] ?? 'open';

        $page = BookingDispute::query()
            ->with(self::RELATIONS)
            ->where('status', $tab === 'open' ? BookingDispute::OPEN : BookingDispute::RESOLVED)
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $this->search($q, mb_strtolower(trim($term))))
            ->when($tab === 'open', fn ($q) => $q->orderBy('created_at'), fn ($q) => $q->orderByDesc('resolved_at'))
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 20)->withQueryString();

        $counts = BookingDispute::query()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');

        return response()->json([
            'data' => $page->getCollection()->map(fn (BookingDispute $d) => $this->present($d))->values(),
            'meta' => [
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'total' => $page->total(),
                'counts' => ['open' => (int) ($counts['open'] ?? 0), 'resolved' => (int) ($counts['resolved'] ?? 0)],
            ],
        ]);
    }

    /** The booking's chat, read-only, so the admin can see what both sides said. */
    public function messages(BookingDispute $dispute): JsonResponse
    {
        $booking = $dispute->booking()->with(['resident.user', 'providerService.provider'])->firstOrFail();
        $residentUserId = $booking->resident->user_id;

        return response()->json(['data' => $booking->messages()->limit(500)->get()->map(fn (Message $m) => [
            'id' => $m->id,
            'from' => $m->sender_id === $residentUserId ? 'resident' : 'provider',
            'body' => $m->body,
            'createdAt' => $m->created_at?->toIso8601String(),
        ])->values()]);
    }

    public function resolve(Request $request, BookingDispute $dispute, BookingCompletion $completion): JsonResponse
    {
        // 'partial': the job counts as done, with an amount taken off the service price (refunded if already paid).
        $data = $request->validate([
            'outcome' => ['required', Rule::in([...BookingDispute::RESOLUTIONS, 'partial'])],
            'amount' => ['required_if:outcome,partial', 'nullable', 'numeric', 'min:1', 'max:1000000'],
            'notes' => ['required', 'string', 'max:1000'],
        ], [
            'outcome.required' => 'Choose how to resolve this report.',
            'amount.required_if' => 'Enter the amount to take off the service price.',
            'amount.min' => 'Enter an amount of at least ₱1.',
            'notes.required' => 'Explain the decision. The resident and the provider will both see it.',
        ]);
        $partial = $data['outcome'] === 'partial';

        $dispute = $completion->resolve($dispute, $request->user(), $partial ? Booking::STATUS_COMPLETED : $data['outcome'],
            trim($data['notes']), $partial ? (float) $data['amount'] : null);
        $dispute->load(self::RELATIONS);

        return response()->json([
            'data' => $this->present($dispute),
            'message' => $dispute->after_completion ? match ($data['outcome']) {
                'partial' => 'Closed: '.PaymentNotification::peso($data['amount']).' goes back to the resident, taken from the provider\'s earnings.'
                    .($dispute->booking->refunds->whereNull('refunded_at')->isNotEmpty() ? ' The refund is listed under Payments > Refunds due.' : ''),
                default => 'Closed: the job stays completed with no change.',
            } : match ($data['outcome']) {
                'partial' => 'Resolved: the job counts as done, with '.PaymentNotification::peso($data['amount']).' taken off the price.'
                    .($dispute->booking->refunds->whereNull('refunded_at')->isNotEmpty() ? ' The refund is listed under Payments > Refunds due.' : ''),
                Booking::STATUS_COMPLETED => 'Resolved: the job counts as done.',
                default => 'Resolved: the booking was cancelled.',
            },
        ]);
    }

    private function search(Builder $query, string $term): void
    {
        $like = "%{$term}%";
        $reference = preg_match('/^(bk-?)?0*(\d+)$/', $term, $m) ? (int) $m[2] : null;

        $query->whereHas('booking', function (Builder $b) use ($like, $reference) {
            $b->where(function (Builder $q) use ($like, $reference) {
                if ($reference) {
                    $q->orWhere('bookings.id', $reference);
                }
                $q->orWhereHas('providerService.provider', fn ($p) => $p->whereRaw('lower(business_name) like ?', [$like]))
                    ->orWhereHas('resident.user', fn ($u) => $u->whereRaw("lower(first_name || ' ' || last_name) like ?", [$like]));
            });
        });
    }

    private function present(BookingDispute $dispute): array
    {
        $booking = $dispute->booking;
        $resident = $booking->resident->user;
        $provider = $booking->providerService->provider;
        $payment = $booking->payment;

        return $dispute->toData($booking->images) + [
            'resolvedBy' => $dispute->resolver ? trim($dispute->resolver->first_name.' '.$dispute->resolver->last_name) : null,
            'booking' => [
                'id' => $booking->id,
                'reference' => $booking->reference(),
                'status' => $booking->status,
                'service' => $booking->providerService->service->name,
                'date' => $booking->booking_date->format('Y-m-d'),
                'time' => substr($booking->booking_time, 0, 5),
                'totalAmount' => (float) $booking->total_amount,
                'servicePrice' => $booking->servicePrice(),
                'platformFee' => (float) $booking->platform_fee,
                // Sent or paid so far, and already refunded, so the admin can see what a partial refund means.
                'paidAmount' => round((float) collect([$payment])->merge($booking->extraPayments)->filter()
                    ->filter(fn ($p) => $p->status === 'paid' || $p->status === 'refunded')->sum('amount'), 2),
                'refunds' => $booking->refunds->map->toData()->values(),
                'markedDoneAt' => $booking->marked_done_at?->toIso8601String(),
                'completedAt' => $booking->completed_at?->toIso8601String(),
                'payment' => $payment ? [
                    'methodLabel' => $payment->methodLabel(),
                    'stage' => $payment->stage($booking),
                ] : null,
            ],
            'resident' => ['name' => trim("{$resident->first_name} {$resident->last_name}"), 'phone' => $resident->phone, 'email' => $resident->email],
            'provider' => ['businessName' => $provider->business_name, 'phone' => $provider->business_phone ?: $provider->user?->phone, 'email' => $provider->user?->email],
        ];
    }
}
