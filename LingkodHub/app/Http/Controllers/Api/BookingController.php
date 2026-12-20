<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Api\Concerns\ReportPhotos;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Barangay;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\Message;
use App\Models\Payment;
use App\Models\PriceAdjustment;
use App\Models\ProviderService;
use App\Models\ResidentProfile;
use App\Models\Setting;
use App\Notifications\BookingNotification;
use App\Services\BookingCompletion;
use App\Services\BookingSchedule;
use App\Services\PaymentService;
use App\Services\PriceChanges;
use App\Services\Rescheduling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** A resident's own bookings. All routes are resident-only. */
class BookingController extends Controller
{
    use ListsBookings;
    use ReportPhotos;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->listBookings($request, Booking::query()->where('resident_id', $this->resident($request)->id));
    }

    /** What a resident can act on, in the order it's checked per booking (the first applies). */
    private const TODO = ['confirm' => 'confirm', 'respondToPrice' => 'price', 'respondToReschedule' => 'reschedule', 'pay' => 'pay'];

    /**
     * For the home page and the My Bookings badge: the bookings waiting on the resident (confirm a finished job,
     * answer a price change or a new time, send a payment) and the next booking to show on the home page.
     * Also for the top bar and the home page: up to three active bookings (the one under way first), unread
     * chat messages, and up to four providers the resident had a finished job with ("book again").
     */
    public function overview(Request $request): JsonResponse
    {
        $resident = $this->resident($request);
        $mine = fn () => Booking::query()->where('resident_id', $resident->id)->with(self::LIST_RELATIONS);
        $unsent = fn ($q) => $q->where('status', Payment::PENDING)->whereNull('submitted_at');

        // Only bookings that can still need something; completed ones only while a payment is still unsent.
        $needsAction = $mine()
            ->whereIn('status', Booking::PAYABLE_STATUSES)
            ->where(fn ($q) => $q->where('status', '!=', Booking::STATUS_COMPLETED)
                ->orWhereHas('payment', $unsent)->orWhereHas('extraPayments', $unsent))
            ->orderBy('booking_date')->orderBy('booking_time')
            ->get()
            ->map(function (Booking $booking) {
                $can = (new BookingResource($booking))->allowedActions('resident');
                $action = collect(self::TODO)->first(fn ($todo, $flag) => $can[$flag] ?? false);

                return $action ? [
                    'id' => $booking->id,
                    'reference' => $booking->reference(),
                    'service' => $booking->providerService?->service?->name,
                    'provider' => $booking->providerName(),
                    'date' => $booking->booking_date->toDateString(),
                    'time' => substr((string) $booking->booking_time, 0, 5),
                    'action' => $action,
                ] : null;
            })
            ->filter()->values();

        // Next to show: a job under way, else the soonest accepted job, else the soonest request.
        $today = now(Booking::TIMEZONE)->toDateString();
        $soonest = fn (array $statuses) => $mine()->whereIn('status', $statuses)
            ->when($statuses !== [Booking::STATUS_IN_PROGRESS], fn ($q) => $q->whereDate('booking_date', '>=', $today))
            ->orderBy('booking_date')->orderBy('booking_time')->first();
        $next = $soonest([Booking::STATUS_IN_PROGRESS])
            ?? $soonest(Booking::UPCOMING_STATUSES)
            ?? $soonest([Booking::STATUS_PENDING]);

        $upcoming = $mine()->whereIn('status', Booking::ACTIVE_STATUSES)
            ->orderByRaw('case when status = ? then 0 when status = ? then 1 else 2 end', [Booking::STATUS_IN_PROGRESS, Booking::STATUS_FOR_CONFIRMATION])
            ->orderBy('booking_date')->orderBy('booking_time')
            ->limit(3)->get();

        $unreadMessages = Message::query()
            ->whereIn('booking_id', Booking::query()->where('resident_id', $resident->id)->select('id'))
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->count();

        // Newest finished job per provider, only providers residents can still book.
        $bookAgain = Booking::query()
            ->where('resident_id', $resident->id)
            ->where('status', Booking::STATUS_COMPLETED)
            ->whereHas('providerService.provider', fn ($q) => $q->listed())
            ->with('providerService.service', 'providerService.provider.user')
            ->orderByDesc('booking_date')->orderByDesc('id')
            ->limit(30)->get()
            ->unique(fn (Booking $booking) => $booking->providerService->provider_id)
            ->take(4)
            ->map(function (Booking $booking) {
                $provider = $booking->providerService->provider;
                $photo = $provider->logo ?: $provider->user?->profile_photo;

                return [
                    'id' => $provider->id,
                    'businessName' => $provider->business_name,
                    'photo' => $photo ? '/storage/'.$photo : null,
                    'isVerified' => true,
                    'averageRating' => (float) $provider->average_rating,
                    'totalReviews' => $provider->total_reviews,
                    'lastService' => $booking->providerService->service?->name,
                    'lastDate' => $booking->booking_date->toDateString(),
                ];
            })
            ->values();

        return response()->json([
            'needsAction' => $needsAction,
            'next' => $next ? new BookingResource($next) : null,
            'upcoming' => BookingResource::collection($upcoming),
            'activeCount' => Booking::where('resident_id', $resident->id)->whereIn('status', Booking::ACTIVE_STATUSES)->count(),
            'unreadMessages' => $unreadMessages,
            'bookAgain' => $bookAgain,
        ]);
    }

    public function show(Request $request, Booking $booking): BookingResource
    {
        $this->ensureOwn($request, $booking);

        return $this->bookingDetail($booking);
    }

    public function store(StoreBookingRequest $request, BookingSchedule $schedule): JsonResponse
    {
        $resident = $this->resident($request);
        $data = $request->validated();

        $providerService = ProviderService::query()
            ->with('service')
            ->where('is_available', true)
            ->whereHas('service', fn ($q) => $q->where('is_active', true))
            ->whereHas('provider', fn ($q) => $q->listed())
            ->find($data['provider_service_id']);

        if (! $providerService) {
            throw ValidationException::withMessages([
                'provider_service_id' => 'This service is no longer available. Please choose another provider.',
            ]);
        }

        $service = $providerService->service;
        $quantity = $service->isPerUnit() ? (int) ($data['quantity'] ?? 1) : 1;
        if ($quantity > ($max = $service->pricingData()['maxQuantity'])) {
            throw ValidationException::withMessages([
                'quantity' => "You can book up to {$max} ".Str::plural($service->price_unit, $max).' at a time. For more, please make another booking.',
            ]);
        }

        $provider = $providerService->provider;
        if ($provider->user_id === $request->user()->id) {
            throw ValidationException::withMessages(['provider_service_id' => "You can't book your own service."]);
        }
        $barangayId = Barangay::where('name', $data['barangay'])->value('id');
        if (! $schedule->servesBarangay($provider, $barangayId)) {
            throw ValidationException::withMessages([
                'barangay' => "{$provider->business_name} does not serve {$data['barangay']}. Please choose a provider who covers your barangay.",
            ]);
        }
        // How long the job keeps the provider busy: their usual time for the service (or the catalogue's), times the units.
        $minutes = $providerService->jobMinutes($quantity);
        $schedule->ensureBookable($provider, $data['booking_date'], $data['booking_time'], minutes: $minutes);

        $alreadyRequested = Booking::query()
            ->where('resident_id', $resident->id)
            ->where('provider_service_id', $providerService->id)
            ->whereDate('booking_date', $data['booking_date'])
            ->where('booking_time', $data['booking_time'].':00')
            ->whereIn('status', [Booking::STATUS_PENDING, ...Booking::BUSY_STATUSES])
            ->exists();
        if ($alreadyRequested) {
            throw ValidationException::withMessages([
                'booking_time' => 'You already have a booking for this service at this time.',
            ]);
        }

        $fee = Setting::platformFee();
        $storedPaths = [];

        try {
            $booking = DB::transaction(function () use ($request, $data, $resident, $providerService, $service, $quantity, $minutes, $fee, $barangayId, &$storedPaths) {
                $booking = Booking::create([
                    'resident_id' => $resident->id,
                    'provider_service_id' => $providerService->id,
                    'barangay_id' => $barangayId,
                    'booking_date' => $data['booking_date'],
                    'booking_time' => $data['booking_time'].':00', // HH:MM:SS, so time comparisons work on every database
                    'duration_minutes' => $minutes,
                    'address' => $data['address'],
                    'notes' => $data['notes'],
                    'platform_fee' => $fee,
                    // Price fixed at booking time: the provider's price (per unit or per job) times the quantity.
                    // For a quote-based service it is the inspection fee; the repair is quoted on site.
                    'quantity' => $quantity,
                    'unit_price' => $providerService->price,
                    'price_unit' => $service->isPerUnit() ? $service->price_unit : null,
                    'quote_based' => $service->isQuoteBased(),
                    'total_amount' => round((float) $providerService->price * $quantity + $fee, 2),
                    'status' => Booking::STATUS_PENDING,
                ]);
                $booking->history()->create(['status' => Booking::STATUS_PENDING, 'changed_by' => $request->user()->id]);
                $booking->payment()->create([
                    'amount' => $booking->total_amount,
                    'payment_method' => $data['payment_method'],
                    'status' => 'pending',
                ]);

                foreach ($request->file('images', []) as $image) {
                    $path = $image->store('booking-images', 'local'); // private disk
                    $storedPaths[] = $path;
                    $booking->images()->create([
                        'uploaded_by' => $request->user()->id,
                        'image_path' => $path,
                        'stage' => 'before',
                    ]);
                }

                return $booking;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($storedPaths);
            throw $e;
        }

        BookingNotification::send($booking, BookingNotification::REQUESTED);

        return $this->bookingDetail($booking)
            ->additional(['message' => $booking->quote_based
                ? 'Inspection request sent. The provider will confirm it soon, then quote the repair after checking.'
                : 'Booking request sent. The provider will confirm it soon.'])
            ->response()
            ->setStatusCode(201);
    }

    public function cancel(Request $request, Booking $booking, PaymentService $payments): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $data['reason'] = isset($data['reason']) ? (trim($data['reason']) ?: null) : null;

        $refundDue = DB::transaction(function () use ($request, $booking, $data, $payments) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if (! in_array($booking->status, [Booking::STATUS_PENDING, ...Booking::UPCOMING_STATUSES], true)) {
                abort(409, "This booking can no longer be cancelled (it is {$booking->status}).");
            }
            // Late cancellations (inside the late-cancel window of an accepted job) need a reason and are recorded.
            $late = $booking->isLateToCancel();
            if ($late && mb_strlen((string) $data['reason']) < 5) {
                throw ValidationException::withMessages(['reason' => 'The job starts in less than '.Setting::lateCancelHours()
                    .' hours, so please tell the provider why you are cancelling (at least 5 characters).']);
            }
            $reason = $data['reason'];
            $booking->cancel_reason = $reason ?: 'Cancelled by the resident.';
            $booking->cancelled_by = 'resident';
            $booking->late_cancellation = $late;
            $booking->changeStatus(Booking::STATUS_CANCELLED, $request->user(), $reason);

            return $payments->bookingClosed($booking);
        });

        BookingNotification::send($booking->refresh(), BookingNotification::CANCELLED_BY_RESIDENT, $data['reason'] ?? null);
        $payments->notifyRefundDue($refundDue);

        return $this->bookingDetail($booking)->additional(['message' => 'Booking cancelled.']);
    }

    /** The provider marked the job done and the resident agrees. */
    public function confirm(Request $request, Booking $booking, BookingCompletion $completion): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $completion->confirm($booking, $request->user());

        return $this->bookingDetail($booking)->additional(['message' => 'Thanks for confirming. The job is now completed.']);
    }

    /** Instead of confirming, the resident tells LingkodHub what went wrong; an admin resolves it. */
    public function reportProblem(Request $request, Booking $booking, BookingCompletion $completion): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(BookingDispute::REASONS))],
            'details' => ['required', 'string', 'min:10', 'max:2000'],
            ...self::photoRules(),
        ], [
            'reason.required' => 'Please choose what went wrong.',
            'details.required' => 'Please describe the problem.',
            'details.min' => 'Please describe the problem in a bit more detail (at least 10 characters).',
            ...self::photoMessages(),
        ]);

        $dispute = $completion->report($booking, $request->user(), $data['reason'], trim($data['details']), $request->file('images', []));

        return $this->bookingDetail($booking)->additional(['message' => $dispute->after_completion
            ? 'Problem reported. The provider can answer, and LingkodHub will look into it and get back to you.'
            : 'Problem reported. LingkodHub will look into it and get back to you.']);
    }

    /** Approve or decline the new price the provider proposed for extra work. */
    public function respondToPrice(Request $request, Booking $booking, PriceChanges $prices): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $approve = $data['decision'] === 'approve';

        $adjustment = $prices->respond($booking, $request->user(), $approve, isset($data['note']) ? (trim($data['note']) ?: null) : null);
        $quote = $adjustment->kind === PriceAdjustment::KIND_QUOTE;

        return $this->bookingDetail($booking)->additional(['message' => match (true) {
            $quote && $approve => 'Quote accepted. The provider can start the repair.',
            $quote => 'Quote declined. You pay the inspection fee only, unless you accept a new quote.',
            $approve => 'New price approved.',
            default => 'Price change declined. The price stays the same.',
        }]);
    }

    /**
     * A new date/time. Before the provider accepts, it changes right away (the provider is told);
     * after that, the provider is asked to accept it.
     */
    public function reschedule(Request $request, Booking $booking, Rescheduling $rescheduling): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $this->validateNewTime($request);
        $reason = isset($data['reason']) ? (trim($data['reason']) ?: null) : null;

        if ($booking->status === Booking::STATUS_PENDING) {
            $rescheduling->changePending($booking, $request->user(), $data['date'], $data['time'], $reason);

            return $this->bookingDetail($booking)->additional(['message' => 'Date and time changed. The provider has been told.']);
        }

        $rescheduling->request($booking, $request->user(), 'resident', $data['date'], $data['time'], $reason);

        return $this->bookingDetail($booking)->additional(['message' => 'New time sent. The provider will accept or decline it.']);
    }

    public function respondToReschedule(Request $request, Booking $booking, Rescheduling $rescheduling): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $accept = $data['decision'] === 'accept';
        $rescheduling->respond($booking, 'resident', $accept, isset($data['note']) ? (trim($data['note']) ?: null) : null);

        return $this->bookingDetail($booking)->additional(['message' => $accept ? 'New time accepted.' : 'New time declined. The booking stays as it was.']);
    }

    public function withdrawReschedule(Request $request, Booking $booking, Rescheduling $rescheduling): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $rescheduling->withdraw($booking, 'resident');

        return $this->bookingDetail($booking)->additional(['message' => 'Request withdrawn.']);
    }

    /** date + time (HH:MM) + optional reason, shared with the provider side. */
    public static function newTimeRules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function validateNewTime(Request $request): array
    {
        return $request->validate(self::newTimeRules(), [
            'date.required' => 'Choose the new date.',
            'time.required' => 'Choose the new time.',
        ]);
    }

    private function resident(Request $request): ResidentProfile
    {
        $resident = $request->user()->residentProfile;
        abort_unless($resident, 403, 'Please complete your resident profile first.');

        return $resident;
    }

    /** Residents can only see their own bookings; others look like they don't exist. */
    private function ensureOwn(Request $request, Booking $booking): void
    {
        abort_unless($booking->resident_id === $this->resident($request)->id, 404);
    }
}
