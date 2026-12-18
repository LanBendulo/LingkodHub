<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingReschedule;
use App\Models\ProviderDayOff;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Notifications\BookingNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A provider's whole days off (holidays, leave). Adding them:
 * - is refused while an accepted job is on those dates: the provider moves or cancels it first, so no
 *   resident is dropped without the usual rules;
 * - declines the requests on those dates that the provider has not answered, and residents' requests to
 *   move a job onto them, telling the residents.
 */
class DaysOff
{
    public function __construct(private PaymentService $payments)
    {
    }

    /** @return array{dayOff: ProviderDayOff, declined: int, reschedulesDeclined: int} */
    public function add(ProviderProfile $provider, User $by, string $start, string $end, ?string $reason): array
    {
        [$dayOff, $declined, $reschedules, $refunds] = DB::transaction(function () use ($provider, $by, $start, $end, $reason) {
            // The same lock as accepting a request, so a job can't be accepted on these dates meanwhile.
            ProviderProfile::query()->lockForUpdate()->find($provider->id);

            if ($provider->daysOff()->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->exists()) {
                throw ValidationException::withMessages([
                    'start_date' => 'Some of these dates are already days off. Remove those first, or choose other dates.',
                ]);
            }

            $jobs = $this->inRange($provider, $start, $end)->whereIn('status', Booking::BUSY_STATUSES)
                ->with('providerService.service')->orderBy('booking_date')->orderBy('booking_time')->get();
            if ($jobs->isNotEmpty()) {
                $this->refuse($jobs);
            }

            $dayOff = $provider->daysOff()->create(['start_date' => $start, 'end_date' => $end, 'reason' => $reason]);

            $refunds = [];
            $declined = $this->inRange($provider, $start, $end)->where('status', Booking::STATUS_PENDING)->lockForUpdate()->get();
            foreach ($declined as $booking) {
                $booking->cancel_reason = 'The provider is not available on '.$booking->booking_date->format('M j').'. Please choose another date or provider.';
                $booking->changeStatus(Booking::STATUS_DECLINED, $by, 'Declined automatically: the provider took the day off.');
                $refunds = [...$refunds, ...$this->payments->bookingClosed($booking)];
            }

            $reschedules = BookingReschedule::query()
                ->where('status', BookingReschedule::PENDING)
                ->where('requested_by_role', 'resident')
                ->whereDate('proposed_date', '>=', $start)->whereDate('proposed_date', '<=', $end)
                ->whereHas('booking', fn ($q) => $q->forProvider($provider->id))
                ->get();
            foreach ($reschedules as $request) {
                $request->update([
                    'status' => BookingReschedule::DECLINED,
                    'response_note' => 'The provider is not available on that day.',
                    'responded_at' => now(),
                ]);
            }

            return [$dayOff, $declined, $reschedules, $refunds];
        });

        foreach ($declined as $booking) {
            BookingNotification::send($booking->refresh(), BookingNotification::DECLINED, $booking->cancel_reason);
        }
        foreach ($reschedules as $request) {
            BookingNotification::sendTo($request->booking, 'resident', BookingNotification::RESCHEDULE_DECLINED,
                $request->summary().' Note: the provider is not available on that day.');
        }
        $this->payments->notifyRefundDue($refunds);

        return ['dayOff' => $dayOff, 'declined' => $declined->count(), 'reschedulesDeclined' => $reschedules->count()];
    }

    private function inRange(ProviderProfile $provider, string $start, string $end)
    {
        return Booking::query()->forProvider($provider->id)
            ->whereDate('booking_date', '>=', $start)->whereDate('booking_date', '<=', $end);
    }

    /** 422 with the accepted jobs in the way, so the page can link to them. */
    private function refuse($jobs): never
    {
        $list = $jobs->map(fn (Booking $b) => $b->reference().' ('.$b->booking_date->format('M j').', '
            .CarbonImmutable::parse($b->booking_time)->format('g:i A').')')->implode(', ');
        $message = 'You have accepted '.($jobs->count() === 1 ? 'a job' : 'jobs').' on these dates: '.$list
            .'. Move '.($jobs->count() === 1 ? 'it' : 'them').' to another day (ask the resident) or cancel first, then add the day off.';

        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => ['start_date' => [$message]],
            'jobs' => $jobs->map(fn (Booking $b) => [
                'id' => $b->id,
                'reference' => $b->reference(),
                'date' => $b->booking_date->format('Y-m-d'),
                'time' => substr($b->booking_time, 0, 5),
                'service' => $b->providerService->service->name,
                'status' => $b->status,
            ])->values(),
        ], 422));
    }
}
