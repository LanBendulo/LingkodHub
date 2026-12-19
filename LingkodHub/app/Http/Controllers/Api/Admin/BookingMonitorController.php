<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingCompletion;
use App\Services\ChatTranscript;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Every booking, for admins. Admins can cancel one that is still active. */
class BookingMonitorController extends Controller
{
    use ListsBookings;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->listBookings($request, Booking::query());
    }

    /** The booking's chat, read only. Every time an admin opens it is recorded in the activity log. */
    public function messages(Request $request, Booking $booking): JsonResponse
    {
        return response()->json(ChatTranscript::forAdmin($request, $booking, 'Booking Monitoring'));
    }

    public function show(Booking $booking): BookingResource
    {
        return $this->bookingDetail($booking);
    }

    public function cancel(Request $request, Booking $booking, BookingCompletion $completion): BookingResource
    {
        $reason = trim($request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Please give a reason. Both the resident and the provider will see it.'],
        )['reason']);

        $completion->adminCancel($booking, $request->user(), $reason);

        return $this->bookingDetail($booking)->additional(['message' => 'Booking cancelled.']);
    }
}
