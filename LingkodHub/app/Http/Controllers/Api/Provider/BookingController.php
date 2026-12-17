<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Notifications\BookingNotification;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Bookings for the logged-in provider's services. All routes are provider-only. */
class BookingController extends Controller
{
    use ListsBookings;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->listBookings($request, Booking::query()->forProvider($this->provider($request)->id));
    }

    public function show(Request $request, Booking $booking): BookingResource
    {
        $this->ensureOwn($request, $booking);

        return $this->bookingDetail($booking);
    }

    public function accept(Request $request, Booking $booking): BookingResource
    {
        return $this->transition($request, $booking, [Booking::STATUS_PENDING], Booking::STATUS_CONFIRMED,
            'Booking accepted.', null, function (Booking $locked) {
                $clash = Booking::query()->forProvider($this->providerId)
                    ->whereKeyNot($locked->id)
                    ->whereDate('booking_date', $locked->booking_date)
                    ->where('booking_time', $locked->booking_time)
                    ->whereIn('status', Booking::BUSY_STATUSES)
                    ->exists();
                abort_if($clash, 409, 'You already have a confirmed job at this date and time.');
            });
    }

    public function decline(Request $request, Booking $booking): BookingResource
    {
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Please tell the resident why you are declining.'],
        )['reason'];

        return $this->transition($request, $booking, [Booking::STATUS_PENDING], Booking::STATUS_DECLINED,
            'Booking declined.', $reason);
    }

    public function start(Request $request, Booking $booking): BookingResource
    {
        return $this->transition($request, $booking, [Booking::STATUS_CONFIRMED, 'scheduled'], Booking::STATUS_IN_PROGRESS,
            'Service started.', null, function (Booking $locked) {
                $today = now(Booking::TIMEZONE)->toDateString();
                abort_if($locked->booking_date->format('Y-m-d') > $today, 422,
                    'You can start this job on '.$locked->booking_date->format('M j, Y').'.');
            });
    }

    public function complete(Request $request, Booking $booking): BookingResource
    {
        return $this->transition($request, $booking, [Booking::STATUS_IN_PROGRESS], Booking::STATUS_COMPLETED,
            'Service completed.', null, null, function (Booking $locked) {
                // Cash is collected on the spot; GCash and Maya stay pending until online payments are added.
                $locked->payment()->where('status', 'pending')->where('payment_method', 'cash')
                    ->update(['status' => 'paid', 'paid_at' => now()]);
            });
    }

    public function cancel(Request $request, Booking $booking): BookingResource
    {
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Please tell the resident why you need to cancel.'],
        )['reason'];

        return $this->transition($request, $booking, [Booking::STATUS_CONFIRMED, 'scheduled'], Booking::STATUS_CANCELLED,
            'Booking cancelled.', $reason);
    }

    private ?int $providerId = null;

    /**
     * Moves a booking from one of $from to $to inside a transaction with the row locked,
     * so two clicks (or two people) can't change it at the same time.
     */
    private function transition(
        Request $request, Booking $booking, array $from, string $to, string $message,
        ?string $reason = null, ?Closure $check = null, ?Closure $after = null,
    ): BookingResource {
        $this->ensureOwn($request, $booking);

        DB::transaction(function () use ($request, $booking, $from, $to, $reason, $check, $after) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            abort_unless(in_array($locked->status, $from, true), 409,
                "This booking can't be changed any more (it is {$locked->status}).");

            if ($check) {
                $check($locked);
            }
            if ($reason !== null) {
                $locked->cancel_reason = $reason;
            }
            $locked->changeStatus($to, $request->user(), $reason);

            if (in_array($to, [Booking::STATUS_DECLINED, Booking::STATUS_CANCELLED], true)) {
                $locked->payment()->where('status', 'pending')->update(['status' => 'failed']);
            }
            if ($after) {
                $after($locked);
            }
        });

        // Tell the resident (after the change is saved).
        BookingNotification::send($booking->refresh(), match ($to) {
            Booking::STATUS_CONFIRMED => BookingNotification::ACCEPTED,
            Booking::STATUS_DECLINED => BookingNotification::DECLINED,
            Booking::STATUS_IN_PROGRESS => BookingNotification::STARTED,
            Booking::STATUS_COMPLETED => BookingNotification::COMPLETED,
            Booking::STATUS_CANCELLED => BookingNotification::CANCELLED_BY_PROVIDER,
        }, $reason);

        return $this->bookingDetail($booking)->additional(['message' => $message]);
    }

    private function provider(Request $request): ProviderProfile
    {
        $provider = $request->user()->providerProfile;
        abort_unless($provider, 403, 'Provider profile not found.');
        $this->providerId = $provider->id;

        return $provider;
    }

    /** Providers can only see bookings for their own services. */
    private function ensureOwn(Request $request, Booking $booking): void
    {
        $providerId = $this->provider($request)->id;
        abort_unless($booking->providerService()->where('provider_id', $providerId)->exists(), 404);
    }
}
