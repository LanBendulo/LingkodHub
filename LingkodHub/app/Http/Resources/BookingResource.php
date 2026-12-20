<?php

namespace App\Http\Resources;

use App\Models\Booking;
use App\Models\BookingImage;
use App\Models\BookingReschedule;
use App\Models\Payment;
use App\Models\PriceAdjustment;
use App\Models\Service;
use App\Models\Setting;
use App\Services\BookingSchedule;
use App\Services\JobTimes;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A booking, shaped for whoever is looking at it (resident, provider or admin).
 *
 * The provider sees the resident's full name and street address while the request
 * waits for an answer and once accepted. Phone numbers (both sides) and the provider
 * owner's full name are shown once the booking is confirmed. Photos are private and
 * get short-lived links.
 *
 * @mixin \App\Models\Booking
 */
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Which side of the booking the viewer is on: one account can be the resident on
        // some bookings and the provider on others, so it comes from the booking itself.
        $user = $request->user();
        $viewer = $user?->role === 'admin' ? 'admin' : ($user ? ($this->participantRole($user) ?? $user->role) : null);
        $isAdmin = $viewer === 'admin';
        $showContact = $isAdmin || $this->contactVisible();
        $showResident = $isAdmin || $this->residentDetailsVisible();

        $providerService = $this->providerService;
        $service = $providerService->service;
        $provider = $providerService->provider;
        $providerOwner = $provider->user;
        $residentUser = $this->resident->user;
        $total = (float) $this->total_amount;
        $fee = (float) $this->platform_fee;

        return [
            'id' => $this->id,
            'reference' => $this->reference(),
            'status' => $this->status,
            'date' => $this->booking_date->format('Y-m-d'),
            'time' => substr($this->booking_time, 0, 5),
            // How long the job keeps the provider busy (the longer end of the estimate, times the units).
            'durationMinutes' => (int) $this->duration_minutes,
            'duration' => BookingSchedule::duration((int) $this->duration_minutes),
            'endTime' => $this->endsAt()->format('H:i'),
            // For the provider, on a request's page: an accepted job it overlaps (it can't be accepted then).
            'clash' => $this->clashData($viewer),
            'barangay' => $this->barangay?->name,
            // Residents always see their own address; providers while the request is pending and once accepted.
            'address' => ($showResident || $viewer === 'resident') ? $this->address : null,
            'contactVisible' => $showContact,
            'notes' => $this->notes,
            'cancelReason' => $this->cancel_reason,
            // Who cancelled, and whether it was inside the late-cancel window of an accepted job (recorded as late).
            'cancellation' => $this->status === Booking::STATUS_CANCELLED ? [
                'by' => $this->cancelled_by,
                'late' => (bool) $this->late_cancellation,
            ] : null,
            'lateCancelFrom' => $this->lateCancelFrom()?->toIso8601String(),
            'isLateToCancel' => $this->isLateToCancel(),
            // The current rules, for the texts that explain them.
            'rules' => [
                'lateCancelHours' => Setting::lateCancelHours(),
                'confirmWithinHours' => Setting::confirmWithinHours(),
            ],
            'reschedules' => $this->reschedules->map->toData()->values(),
            'servicePrice' => round($total - $fee, 2),
            // What was booked: e.g. 3 x ₱500 per aircon. servicePrice can differ later if a price change was approved.
            'quantity' => (int) $this->quantity,
            'unitPrice' => $this->unit_price === null ? null : (float) $this->unit_price,
            ...collect(Service::unitFields($this->price_unit, (int) $this->quantity))->except('maxQuantity')->all(),
            'quantityLabel' => $this->quantityLabel(),
            // The price is no longer quantity x unit price (a price change, or an amount taken off by an admin).
            'priceChanged' => ! $this->quote_based && $this->unit_price !== null
                && abs(round($total - $fee, 2) - round((float) $this->unit_price * max(1, (int) $this->quantity), 2)) > 0.005,
            // 'quote': booked as an inspection (unitPrice is the inspection fee); the repair is quoted on site.
            'pricing' => $this->quote_based ? 'quote' : ($this->price_unit ? 'unit' : 'job'),
            'quote' => $this->quoteData(),
            'platformFee' => $fee,
            'totalAmount' => $total,
            'createdAt' => $this->created_at?->toIso8601String(),
            'startedAt' => $this->started_at?->toIso8601String(),
            'markedDoneAt' => $this->marked_done_at?->toIso8601String(),
            // How long the job really took, from Start to Mark as done.
            'actualMinutes' => $this->actual_minutes,
            'actualTime' => $this->actual_minutes === null ? null : JobTimes::label(max(1, $this->actual_minutes)),
            'autoConfirmAt' => $this->autoConfirmAt()?->toIso8601String(),
            'dispute' => $this->whenLoaded('dispute', fn () => $this->dispute?->toData($this->relationLoaded('images') ? $this->images : null)),
            // A completed job can still be reported until then (detail page only, when there is no report yet).
            // (whenLoaded would skip the callback when there is no dispute, so check the relation directly.)
            'reportUntil' => $this->when($this->relationLoaded('dispute'), fn () => $this->dispute ? null : $this->lateReportUntil()?->toIso8601String()),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'service' => [
                'id' => $providerService->id,
                'serviceId' => $service->id,
                'name' => $service->name,
                'category' => $service->category?->name,
                'categoryIcon' => $service->category?->icon,
                'description' => $service->description,
                'estimatedDuration' => $service->estimated_duration,
                'minPrice' => (float) $service->min_price,
                'maxPrice' => (float) $service->max_price,
                'basePrice' => (float) $service->base_price,
            ],
            'provider' => [
                'id' => $provider->id,
                'businessName' => $this->resource->providerName(),
                'ownerName' => $this->personName($providerOwner, $showContact),
                'photo' => ($provider->logo ?: $providerOwner->profile_photo) ? '/storage/'.($provider->logo ?: $providerOwner->profile_photo) : null,
                'isVerified' => $provider->verification_status === 'approved',
                'averageRating' => (float) $provider->average_rating,
                'totalReviews' => $provider->total_reviews,
                'phone' => $showContact ? ($provider->business_phone ?: $providerOwner->phone) : null,
                'lateCancellations' => $isAdmin && $this->relationLoaded('history') ? $provider->lateCancellationCount() : null,
            ],
            'resident' => [
                'name' => $this->personName($residentUser, $showResident),
                'photo' => $residentUser->profile_photo ? '/storage/'.$residentUser->profile_photo : null,
                'phone' => $showContact ? $residentUser->phone : null,
                'email' => $isAdmin ? $residentUser->email : null,
                // Helps providers (and admins) judge a request; only on the detail page.
                'lateCancellations' => $viewer !== 'resident' && $this->relationLoaded('history')
                    ? $this->resident->lateCancellationCount() : null,
            ],
            'payment' => $this->payment ? $this->paymentData($this->payment, $viewer) : null,
            // Extra charges after a price increase, when a GCash/Maya payment had already been sent.
            'extraPayments' => $this->extraPayments->map(fn (Payment $p) => $this->paymentData($p, $viewer))->values(),
            // Part of the payment sent back while the job still counted as done (detail page only).
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map->toData()->values()),
            // Paid above the current total (the price went down): refunded once the job is done.
            'refundOnCompletion' => PaymentService::pendingOverpayment($this->resource),
            'priceAdjustments' => $this->whenLoaded('priceAdjustments', fn () => $this->priceAdjustments->map->toData()->values()),
            'review' => $this->review ? [
                'id' => $this->review->id,
                'rating' => $this->review->rating,
                'review' => $this->review->review,
                'createdAt' => $this->review->created_at?->toIso8601String(),
                'editedAt' => $this->review->edited_at?->toIso8601String(),
                'editableUntil' => $this->review->editableUntil()->toIso8601String(),
                'canEdit' => $viewer === 'resident' && $this->review->isEditable(),
                'reply' => $this->review->replyData(),
            ] : null,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($image) => [
                'id' => $image->id,
                'stage' => $image->stage,
                'caption' => $image->caption,
                'by' => $image->uploaded_by === $residentUser->id ? 'resident' : 'provider',
                'createdAt' => $image->created_at?->toIso8601String(),
                'url' => BookingImage::signedPath($image->image_path),
                // Providers can remove their own work photos while the job is in progress.
                'canDelete' => $viewer === 'provider' && in_array($image->stage, BookingImage::WORK_STAGES, true)
                    && $image->uploaded_by === $request->user()?->id && $this->status === Booking::STATUS_IN_PROGRESS,
            ])->values()),
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($entry) => [
                'status' => $entry->status,
                'remarks' => $entry->remarks,
                'by' => $entry->changed_by ? $entry->changedBy?->role : 'system',
                'at' => $entry->created_at?->toIso8601String(),
            ])->values()),
            'can' => $this->allowedActions($viewer),
        ];
    }

    /** What the viewer may do next, so the pages only show buttons that will work. Needs LIST_RELATIONS loaded. */
    public function allowedActions(?string $viewer): array
    {
        $status = $this->status;
        $today = now(Booking::TIMEZONE)->toDateString();
        $stage = $this->payment?->stage($this->resource);
        $receipt = in_array($stage, [Payment::STAGE_PAID, Payment::STAGE_REFUND_DUE, Payment::STAGE_REFUNDED], true);
        $awaiting = $stage === Payment::STAGE_AWAITING_PAYMENT
            || $this->extraPayments->contains(fn (Payment $p) => $p->stage($this->resource) === Payment::STAGE_AWAITING_PAYMENT);
        $pendingPrice = $this->priceAdjustments->contains('status', PriceAdjustment::PENDING);
        // On an inspection, the provider quotes first; ordinary price changes come after a quote is accepted.
        $quoting = $this->quote_based && $this->quoteStatus() !== 'approved';
        $inProgress = $status === Booking::STATUS_IN_PROGRESS;
        $upcoming = in_array($status, Booking::UPCOMING_STATUSES, true);
        $openRequest = $this->reschedules->firstWhere('status', BookingReschedule::PENDING);
        $askedBy = $upcoming ? $openRequest?->requested_by_role : null;

        return match ($viewer) {
            'resident' => [
                'cancel' => $status === Booking::STATUS_PENDING || $upcoming,
                // Before the provider accepts: change it directly. After: ask (one open request at a time).
                'reschedule' => $status === Booking::STATUS_PENDING || ($upcoming && ! $openRequest),
                'respondToReschedule' => $askedBy === 'provider',
                'withdrawReschedule' => $askedBy === 'resident',
                'review' => $status === Booking::STATUS_COMPLETED && ! $this->review,
                'confirm' => $status === Booking::STATUS_FOR_CONFIRMATION,
                // Before confirming, or (detail page, no report yet) within a few days after completion.
                'report' => $status === Booking::STATUS_FOR_CONFIRMATION
                    || ($this->relationLoaded('dispute') && ! $this->dispute && $this->lateReportUntil()?->isFuture()),
                'pay' => $awaiting && in_array($status, Booking::PAYABLE_STATUSES, true),
                'receipt' => $receipt,
                'respondToPrice' => $inProgress && $pendingPrice,
            ],
            'provider' => [
                'accept' => $status === Booking::STATUS_PENDING,
                'decline' => $status === Booking::STATUS_PENDING,
                'start' => $status === Booking::STATUS_CONFIRMED && $this->booking_date->format('Y-m-d') <= $today,
                'complete' => $inProgress,
                'sendQuote' => $inProgress && $quoting && ! $pendingPrice,
                'proposePrice' => $inProgress && ! $quoting && ! $pendingPrice,
                'withdrawPrice' => $inProgress && $pendingPrice,
                'addPhotos' => $inProgress,
                'cancel' => $upcoming,
                'reschedule' => $upcoming && ! $openRequest,
                'respondToReschedule' => $askedBy === 'resident',
                'withdrawReschedule' => $askedBy === 'provider',
                'confirmCash' => $stage === Payment::STAGE_CASH_DUE
                    && in_array($status, Booking::STARTED_STATUSES, true),
                'receipt' => $receipt,
                'answerReport' => $this->relationLoaded('dispute') && $this->dispute?->isOpen() && $this->dispute->responded_at === null,
            ],
            'admin' => [
                'cancel' => in_array($status, Booking::ACTIVE_STATUSES, true),
            ],
            default => [],
        };
    }

    private function clashData(?string $viewer): ?array
    {
        if ($viewer !== 'provider' || $this->status !== Booking::STATUS_PENDING || ! $this->relationLoaded('history')) {
            return null;
        }
        $clash = app(BookingSchedule::class)->clash($this->providerService->provider_id, $this->booking_date->format('Y-m-d'),
            substr($this->booking_time, 0, 5), (int) $this->duration_minutes, $this->id);

        return $clash ? ['reference' => $clash->reference(), 'message' => BookingSchedule::clashMessage($clash)] : null;
    }

    /** Where the quote of an inspection stands (null for other bookings). Needs priceAdjustments (loaded on demand). */
    private function quoteData(): ?array
    {
        if (! $this->quote_based) {
            return null;
        }
        $quotes = $this->priceAdjustments->where('kind', PriceAdjustment::KIND_QUOTE);
        $current = $quotes->firstWhere('status', PriceAdjustment::APPROVED)
            ?? $quotes->firstWhere('status', PriceAdjustment::PENDING)
            ?? $quotes->sortByDesc('id')->first();

        return [
            'status' => $this->quoteStatus(),
            'inspectionFee' => (float) $this->unit_price,
            'amount' => $current ? (float) $current->proposed_price : null,
            'reason' => $current?->reason,
            'inspectionOnly' => $this->isInspectionOnly(),
        ];
    }

    private function paymentData(Payment $payment, ?string $viewer): array
    {
        $stage = $payment->stage($this->resource);
        $payTo = null;
        if ($viewer === 'resident' && $stage === Payment::STAGE_AWAITING_PAYMENT) {
            $account = Setting::paymentMethods()[$payment->payment_method] ?? null;
            $payTo = $account && $account['enabled']
                ? ['accountName' => $account['accountName'], 'accountNumber' => $account['accountNumber']]
                : null;
        }

        return [
            'id' => $payment->id,
            'kind' => $payment->kind,
            'method' => $payment->payment_method,
            'methodLabel' => $payment->methodLabel(),
            'status' => $payment->status,
            'stage' => $stage,
            'amount' => (float) $payment->amount,
            'receiptNumber' => $payment->receiptNumber(),
            'referenceNumber' => $payment->reference_number,
            'submittedAt' => $payment->submitted_at?->toIso8601String(),
            'paidAt' => $payment->paid_at?->toIso8601String(),
            // Why the last reference number was not accepted (shown until a new one is sent).
            'remarks' => $stage === Payment::STAGE_AWAITING_PAYMENT || $stage === Payment::STAGE_FAILED ? $payment->remarks : null,
            'refundedAt' => $payment->refunded_at?->toIso8601String(),
            'refundReference' => $payment->refund_reference,
            'payTo' => $payTo,
        ];
    }

    private function personName($user, bool $full): string
    {
        return $full
            ? trim("{$user->first_name} {$user->last_name}")
            : trim($user->first_name.' '.mb_substr($user->last_name, 0, 1).'.');
    }
}
