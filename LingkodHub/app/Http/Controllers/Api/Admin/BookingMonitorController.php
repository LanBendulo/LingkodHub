<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Read-only view of every booking, for admins. */
class BookingMonitorController extends Controller
{
    use ListsBookings;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->listBookings($request, Booking::query());
    }

    public function show(Booking $booking): BookingResource
    {
        return $this->bookingDetail($booking);
    }
}
