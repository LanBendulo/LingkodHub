<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Barangay;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\ResidentProfile;
use App\Models\Setting;
use App\Notifications\BookingNotification;
use App\Services\BookingCompletion;
use App\Services\PaymentService;
use App\Services\PriceChanges;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** A resident's own bookings. All routes are resident-only. */
class BookingController extends Controller
{
    use ListsBookings;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->listBookings($request, Booking::query()->where('resident_id', $this->resident($request)->id));
    }

    public function show(Request $request, Booking $booking): BookingResource
    {
        $this->ensureOwn($request, $booking);

        return $this->bookingDetail($booking);
    }

    public function store(StoreBookingRequest $request): JsonResponse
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

        $this->ensureTimeIsBookable($providerService->provider_id, $data['booking_date'], $data['booking_time']);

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
            $booking = DB::transaction(function () use ($request, $data, $resident, $providerService, $fee, &$storedPaths) {
                $booking = Booking::create([
                    'resident_id' => $resident->id,
                    'provider_service_id' => $providerService->id,
                    'barangay_id' => Barangay::where('name', $data['barangay'])->value('id'),
                    'booking_date' => $data['booking_date'],
                    'booking_time' => $data['booking_time'].':00', // HH:MM:SS, so time comparisons work on every database
                    'address' => $data['address'],
                    'notes' => $data['notes'],
                    'platform_fee' => $fee,
                    'total_amount' => (float) $providerService->price + $fee, // price fixed at booking time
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
            ->additional(['message' => 'Booking request sent. The provider will confirm it soon.'])
            ->response()
            ->setStatusCode(201);
    }

    public function cancel(Request $request, Booking $booking, PaymentService $payments): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $refundDue = DB::transaction(function () use ($request, $booking, $data, $payments) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if (! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED], true)) {
                abort(409, "This booking can no longer be cancelled (it is {$booking->status}).");
            }
            $reason = $data['reason'] ?? null;
            $booking->cancel_reason = $reason ?: 'Cancelled by the resident.';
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
        ], [
            'reason.required' => 'Please choose what went wrong.',
            'details.required' => 'Please describe the problem.',
            'details.min' => 'Please describe the problem in a bit more detail (at least 10 characters).',
        ]);

        $completion->report($booking, $request->user(), $data['reason'], trim($data['details']));

        return $this->bookingDetail($booking)
            ->additional(['message' => 'Problem reported. LingkodHub will look into it and get back to you.']);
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

        $prices->respond($booking, $request->user(), $approve, isset($data['note']) ? (trim($data['note']) ?: null) : null);

        return $this->bookingDetail($booking)->additional(['message' => $approve
            ? 'New price approved.'
            : 'Price change declined. The price stays the same.']);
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

    /**
     * The time must be in the future, inside the provider's working hours (if they set any),
     * and not taken by a job the provider has already accepted.
     */
    private function ensureTimeIsBookable(int $providerId, string $date, string $time): void
    {
        $start = CarbonImmutable::parse("{$date} {$time}", Booking::TIMEZONE);
        if ($start->isPast()) {
            throw ValidationException::withMessages(['booking_time' => 'Please choose a time later than now.']);
        }

        $provider = ProviderProfile::with('availability')->find($providerId);
        $slots = $provider->availability->where('is_available', true);
        if ($slots->isNotEmpty()) {
            $fits = $slots->contains(fn ($slot) => $slot->day_of_week === $start->dayOfWeek
                && substr($slot->start_time, 0, 5) <= $time && $time < substr($slot->end_time, 0, 5));
            if (! $fits) {
                throw ValidationException::withMessages([
                    'booking_time' => 'The provider does not work at this time. Please check their working hours.',
                ]);
            }
        }

        $taken = Booking::query()->forProvider($providerId)
            ->whereDate('booking_date', $date)
            ->where('booking_time', $time.':00')
            ->whereIn('status', Booking::BUSY_STATUSES)
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages([
                'booking_time' => 'The provider is already booked at this time. Please choose another time.',
            ]);
        }
    }
}
