<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Setting;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Admins: check e-wallet payments, send refunds, and set the fee and LingkodHub's accounts. */
class PaymentController extends Controller
{
    public const TABS = ['verify', 'refunds', 'all'];

    public function __construct(private PaymentService $payments)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(self::TABS)],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $query = Payment::query()->with([
            'booking.providerService.service', 'booking.providerService.provider', 'booking.resident.user', 'confirmedBy',
        ]);

        match ($filters['tab'] ?? 'verify') {
            'verify' => $query->forVerification()->orderBy('submitted_at'),
            'refunds' => $query->refundDue()->orderBy('updated_at'),
            default => $query->orderByDesc('updated_at'),
        };
        $query->orderByDesc('id');

        if ($term = mb_strtolower(trim($filters['q'] ?? ''))) {
            $like = "%{$term}%";
            $bookingId = preg_match('/^(bk-?)?0*(\d+)$/', $term, $m) ? (int) $m[2] : null;
            $query->where(function ($q) use ($like, $bookingId) {
                $q->whereRaw('lower(reference_number) like ?', [$like])
                    ->orWhereHas('booking.resident.user', fn ($u) => $u->whereRaw("lower(first_name || ' ' || last_name) like ?", [$like]))
                    ->orWhereHas('booking.providerService.provider', fn ($p) => $p->whereRaw('lower(business_name) like ?', [$like]));
                if ($bookingId) {
                    $q->orWhere('booking_id', $bookingId);
                }
            });
        }

        return PaymentResource::collection($query->paginate($filters['per_page'] ?? 20)->withQueryString())
            ->additional(['meta' => ['counts' => [
                'verify' => Payment::query()->forVerification()->count(),
                'refunds' => self::refundsDueCount(),
            ]]]);
    }

    /** Whole payments of cancelled bookings to send back, plus partial refunds on jobs that still counted as done. */
    public static function refundsDueCount(): int
    {
        return Payment::query()->refundDue()->count() + Refund::query()->due()->count();
    }

    /** Partial refunds: all still due (oldest first) and the 20 sent most recently. */
    public function partRefunds(): JsonResponse
    {
        $with = ['booking.providerService.service', 'booking.providerService.provider', 'booking.resident.user', 'booking.payment', 'refundedBy'];

        return response()->json(['data' => [
            'due' => Refund::query()->due()->with($with)->orderBy('created_at')->orderBy('id')->get()->map(fn (Refund $r) => $this->refundData($r))->values(),
            'sent' => Refund::query()->whereNotNull('refunded_at')->with($with)->orderByDesc('refunded_at')->orderByDesc('id')
                ->limit(20)->get()->map(fn (Refund $r) => $this->refundData($r))->values(),
        ]]);
    }

    public function sendPartRefund(Request $request, Refund $refund): JsonResponse
    {
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:100']]);
        $refund = $this->payments->sendPartRefund($refund, $request->user(), isset($data['reference']) ? trim($data['reference']) ?: null : null);

        return response()->json([
            'data' => $this->refundData($refund->load(['booking.providerService.service', 'booking.providerService.provider', 'booking.resident.user', 'booking.payment', 'refundedBy'])),
            'message' => 'Refund recorded. The resident has been told.',
        ]);
    }

    private function refundData(Refund $refund): array
    {
        $booking = $refund->booking;
        $resident = $booking->resident->user;
        $payment = $booking->payment;

        return $refund->toData() + [
            'refundedBy' => $refund->refundedBy ? trim($refund->refundedBy->first_name.' '.$refund->refundedBy->last_name) : null,
            'booking' => [
                'id' => $booking->id,
                'reference' => $booking->reference(),
                'status' => $booking->status,
                'date' => $booking->booking_date->format('Y-m-d'),
                'service' => $booking->providerService->service->name,
                'provider' => $booking->providerService->provider->business_name,
                'totalAmount' => (float) $booking->total_amount,
                'platformFee' => (float) $booking->platform_fee,
            ],
            'method' => $payment?->payment_method,
            'methodLabel' => $payment?->methodLabel(),
            'resident' => ['name' => trim($resident->first_name.' '.$resident->last_name), 'phone' => $resident->phone, 'email' => $resident->email],
        ];
    }

    public function verify(Request $request, Payment $payment): JsonResponse
    {
        $payment = $this->payments->verify($payment, $request->user());

        return $this->done($payment, $payment->stage() === Payment::STAGE_REFUND_DUE
            ? 'Payment confirmed. The booking was cancelled, so it is now listed under refunds.'
            : 'Payment confirmed. The resident and provider have been told.');
    }

    public function reject(Request $request, Payment $payment): JsonResponse
    {
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:300']],
            ['reason.required' => 'Please tell the resident why the payment could not be confirmed.'],
        )['reason'];

        return $this->done($this->payments->reject($payment, $reason), 'Payment rejected. The resident can send the reference again.');
    }

    public function refund(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:100']]);

        return $this->done($this->payments->refund($payment, $request->user(), $data['reference'] ?? null), 'Refund recorded. The resident has been told.');
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => $this->settingsData()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $mobile = ['nullable', 'string', 'regex:/^09\d{9}$/'];
        $data = $request->validate([
            'platform_fee' => ['required', 'numeric', 'between:0,1000'],
            'gcash_account_name' => ['nullable', 'string', 'max:100', 'required_with:gcash_number'],
            'gcash_number' => [...$mobile, 'required_with:gcash_account_name'],
            'maya_account_name' => ['nullable', 'string', 'max:100', 'required_with:maya_number'],
            'maya_number' => [...$mobile, 'required_with:maya_account_name'],
        ], [
            'gcash_number.regex' => 'Use an 11-digit mobile number starting with 09.',
            'maya_number.regex' => 'Use an 11-digit mobile number starting with 09.',
            '*.required_with' => 'Enter both the account name and number, or leave both empty to turn this method off.',
        ], [
            'platform_fee' => 'platform fee',
        ]);

        foreach (Setting::PAYMENT_KEYS as $key) {
            $value = $data[$key] ?? null;
            Setting::put($key, $key === 'platform_fee' ? round((float) $value, 2) : ($value === null ? null : trim($value)));
        }

        return response()->json([
            'data' => $this->settingsData(),
            'message' => 'Payment settings saved. New bookings will use them.',
        ]);
    }

    private function settingsData(): array
    {
        return [
            'platformFee' => Setting::platformFee(),
            'methods' => array_values(Setting::paymentMethods()),
        ];
    }

    private function done(Payment $payment, string $message): JsonResponse
    {
        return (new PaymentResource($payment->load([
            'booking.providerService.service', 'booking.providerService.provider', 'booking.resident.user', 'confirmedBy',
        ])))->additional(['message' => $message])->response();
    }
}
