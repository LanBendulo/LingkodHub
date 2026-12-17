<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Setting;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Payment steps taken by residents and providers on their own bookings. */
class PaymentController extends Controller
{
    use ListsBookings;

    public function __construct(private PaymentService $payments)
    {
    }

    /** Fee and the ways to pay, for the booking form and the payment card. */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'platformFee' => Setting::platformFee(),
            'methods' => array_values(Setting::paymentMethods()),
        ]]);
    }

    /** Resident: "I sent the money, here is the reference number." */
    public function submit(Request $request, Booking $booking): BookingResource
    {
        abort_unless($booking->resident_id === $request->user()->residentProfile?->id, 404);

        $data = $request->validate(
            [
                'reference_number' => ['required', 'string', 'regex:/^[A-Za-z0-9\- ]{6,40}$/'],
                'payment_id' => ['nullable', 'integer'], // which payment, when there is an extra charge too
            ],
            [
                'reference_number.required' => 'Please enter the reference number from your receipt.',
                'reference_number.regex' => 'Reference numbers are 6 to 40 letters or numbers.',
            ],
        );

        $this->payments->submitReference($booking, strtoupper(str_replace(' ', '', $data['reference_number'])), $data['payment_id'] ?? null);

        return $this->bookingDetail($booking)
            ->additional(['message' => 'Thanks! We will check your payment and let you know once it is confirmed.']);
    }

    /** Provider: "The resident paid me in cash." */
    public function confirmCash(Request $request, Booking $booking): BookingResource
    {
        $providerId = $request->user()->providerProfile?->id;
        abort_unless($providerId && $booking->providerService()->where('provider_id', $providerId)->exists(), 404);

        $this->payments->confirmCash($booking, $request->user());

        return $this->bookingDetail($booking)->additional(['message' => 'Cash payment recorded. The resident can now see their receipt.']);
    }
}
