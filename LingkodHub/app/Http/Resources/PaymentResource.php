<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment as admins see it on the Payments page.
 *
 * @mixin \App\Models\Payment
 */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $booking = $this->booking;
        $resident = $booking->resident->user;

        return [
            'id' => $this->id,
            'receiptNumber' => $this->receiptNumber(),
            'kind' => $this->kind,
            'method' => $this->payment_method,
            'methodLabel' => $this->methodLabel(),
            'status' => $this->status,
            'stage' => $this->stage($booking),
            'amount' => (float) $this->amount,
            'referenceNumber' => $this->reference_number,
            'remarks' => $this->remarks,
            'submittedAt' => $this->submitted_at?->toIso8601String(),
            'paidAt' => $this->paid_at?->toIso8601String(),
            'confirmedBy' => $this->confirmedBy ? [
                'name' => trim($this->confirmedBy->first_name.' '.$this->confirmedBy->last_name),
                'role' => $this->confirmedBy->role,
            ] : null,
            'refundedAt' => $this->refunded_at?->toIso8601String(),
            'refundReference' => $this->refund_reference,
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'booking' => [
                'id' => $booking->id,
                'reference' => $booking->reference(),
                'status' => $booking->status,
                'date' => $booking->booking_date->format('Y-m-d'),
                'service' => $booking->providerService->service->name,
                'provider' => $booking->providerService->provider->business_name,
                'servicePrice' => round((float) $booking->total_amount - (float) $booking->platform_fee, 2),
                'platformFee' => (float) $booking->platform_fee,
            ],
            'resident' => [
                'name' => trim($resident->first_name.' '.$resident->last_name),
                'phone' => $resident->phone,
                'email' => $resident->email,
            ],
        ];
    }
}
