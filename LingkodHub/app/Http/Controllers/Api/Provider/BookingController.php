<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Api\BookingController as ResidentBookingController;
use App\Http\Controllers\Api\Concerns\ListsBookings;
use App\Http\Controllers\Api\Concerns\ReportPhotos;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\BookingImage;
use App\Models\PriceAdjustment;
use App\Models\ProviderProfile;
use App\Models\Setting;
use App\Notifications\BookingNotification;
use App\Services\BookingCompletion;
use App\Services\BookingSchedule;
use App\Services\PaymentService;
use App\Services\PriceChanges;
use App\Services\Rescheduling;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Bookings for the logged-in provider's services. All routes are provider-only. */
class BookingController extends Controller
{
    use ListsBookings;
    use ReportPhotos;

    public function __construct(private PaymentService $payments, private BookingSchedule $schedule)
    {
    }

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
                abort_if($locked->scheduledAt()->isPast(), 409,
                    'The appointment time for this request has passed, so it can no longer be accepted.');
                // One accept at a time per provider, so two overlapping requests can't both be accepted.
                ProviderProfile::query()->lockForUpdate()->find($this->providerId);
                $clash = $this->schedule->clash($this->providerId, $locked->booking_date->format('Y-m-d'),
                    substr($locked->booking_time, 0, 5), $locked->duration_minutes, $locked->id);
                if ($clash) {
                    abort(409, BookingSchedule::clashMessage($clash));
                }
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
        return $this->transition($request, $booking, Booking::UPCOMING_STATUSES, Booking::STATUS_IN_PROGRESS,
            'Service started.', null, function (Booking $locked) {
                $today = now(Booking::TIMEZONE)->toDateString();
                abort_if($locked->booking_date->format('Y-m-d') > $today, 422,
                    'You can start this job on '.$locked->booking_date->format('M j, Y').'.');
            });
    }

    public function complete(Request $request, Booking $booking): BookingResource
    {
        // The resident confirms (or reports a problem); it is confirmed automatically if they don't answer.
        $hours = Setting::confirmWithinHours();

        // An inspection with no accepted quote ends as "inspection only": the resident pays the inspection fee.
        $booking->load('priceAdjustments');
        $inspectionOnly = $booking->isInspectionOnly();

        return $this->transition($request, $booking, [Booking::STATUS_IN_PROGRESS], Booking::STATUS_FOR_CONFIRMATION,
            $inspectionOnly
                ? "Visit finished as inspection only. The resident has {$hours} hours to confirm it."
                : "Marked as done. The resident has {$hours} hours to confirm it.",
            null,
            function (Booking $locked) use ($hours) {
                abort_if($locked->priceAdjustments()->where('status', PriceAdjustment::PENDING)->exists(), 409,
                    'The resident has not answered your '.($locked->quote_based ? 'quote or ' : '').'price change yet. Wait for them, or withdraw it.');
                $locked->load('priceAdjustments');
                if ($locked->isInspectionOnly()) {
                    abort_unless($locked->images()->whereIn('stage', ['during', 'after'])->exists(), 422,
                        'Add at least one photo of what you found before finishing the visit.');
                } else {
                    abort_unless($locked->images()->where('stage', 'after')->exists(), 422,
                        'Add at least one "after" photo of the finished work before marking the job as done.');
                }
                $locked->marked_done_at = now();
                $locked->auto_confirm_at = now()->addHours($hours);
            }, $inspectionOnly ? 'Inspection only: no repair was done, so only the inspection fee is charged.' : null);
    }

    /** Extra work agreed on site: propose a new service price for the resident to approve. */
    public function proposePrice(Request $request, Booking $booking, PriceChanges $prices): BookingResource
    {
        $this->ensureOwn($request, $booking);
        // Labour plus parts (each: name, quantity, price per piece). A bare 'price' (the new total, no breakdown)
        // is still accepted from older clients.
        $max = PriceAdjustment::MAX_PRICE;
        $data = $request->validate([
            'labor' => ['required_without:price', 'nullable', 'numeric', 'min:0', "max:{$max}"],
            'price' => ['required_without:labor', 'nullable', 'numeric', 'min:1', "max:{$max}"],
            'parts' => ['nullable', 'array', 'max:'.PriceAdjustment::MAX_PARTS],
            'parts.*.name' => ['required', 'string', 'max:100'],
            'parts.*.quantity' => ['required', 'integer', 'between:1,100'],
            'parts.*.price' => ['required', 'numeric', 'min:0', "max:{$max}"],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'labor.required_without' => 'Enter the price for your labour.',
            'price.required_without' => 'Enter the new price for your service.',
            'price.max' => 'The price can be at most ₱'.number_format($max).'.',
            'parts.max' => 'List at most '.PriceAdjustment::MAX_PARTS.' parts. Group small items together.',
            'parts.*.name.required' => 'Name each part, e.g. "Faucet cartridge".',
            'parts.*.quantity.*' => 'Enter how many of each part (1 to 100).',
            'parts.*.price.*' => 'Enter the price of each part.',
            'reason.required' => 'Explain what changed, e.g. the extra work or part needed.',
            'reason.min' => 'Explain what changed in a few more words.',
        ]);

        $breakdown = isset($data['labor']) ? [
            'labor' => round((float) $data['labor'], 2),
            'parts' => array_map(fn (array $p) => [
                'name' => trim($p['name']), 'quantity' => (int) $p['quantity'], 'price' => round((float) $p['price'], 2),
            ], array_values($data['parts'] ?? [])),
        ] : null;
        $total = $breakdown
            ? round($breakdown['labor'] + array_sum(array_map(fn ($p) => $p['quantity'] * $p['price'], $breakdown['parts'])), 2)
            : round((float) $data['price'], 2);
        if ($total < 1 || $total > $max) {
            throw ValidationException::withMessages(['price' => $total < 1
                ? 'Enter the price for your labour, parts or both.'
                : 'The total can be at most ₱'.number_format($max).'.']);
        }

        $adjustment = $prices->propose($booking, $request->user(), $total, trim($data['reason']), $breakdown);

        return $this->bookingDetail($booking)->additional(['message' => $adjustment->kind === PriceAdjustment::KIND_QUOTE
            ? 'Quote sent. The resident will accept or decline it.'
            : 'Price change sent. The resident will be asked to approve it.']);
    }

    public function withdrawPrice(Request $request, Booking $booking, PriceChanges $prices): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $prices->withdraw($booking);

        return $this->bookingDetail($booking)->additional(['message' => 'Price change withdrawn.']);
    }

    /** Proof of work: "during" and "after" photos, while the job is in progress. */
    public function addPhotos(Request $request, Booking $booking): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate([
            'stage' => ['required', Rule::in(['during', 'after'])],
            'caption' => ['nullable', 'string', 'max:200'],
            'images' => ['required', 'array', 'min:1', 'max:5'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'images.required' => 'Choose at least one photo.',
            'images.max' => 'You can add up to 5 photos at a time.',
            'images.*.max' => 'Each photo must be 5 MB or smaller.',
            'images.*.image' => 'Photos must be images (JPG, PNG or WebP).',
            'images.*.mimes' => 'Photos must be images (JPG, PNG or WebP).',
        ]);

        $stored = [];
        try {
            DB::transaction(function () use ($request, $booking, $data, &$stored) {
                $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                abort_unless($locked->status === Booking::STATUS_IN_PROGRESS, 409, 'You can add work photos while the job is in progress.');
                $existing = $locked->images()->whereIn('stage', ['during', 'after'])->count();
                abort_if($existing + count($data['images']) > self::MAX_WORK_PHOTOS, 422,
                    'A job can have up to '.self::MAX_WORK_PHOTOS.' work photos. Remove some first.');

                foreach ($data['images'] as $image) {
                    $path = $image->store('booking-images', 'local'); // private disk
                    $stored[] = $path;
                    $locked->images()->create([
                        'uploaded_by' => $request->user()->id, 'image_path' => $path,
                        'stage' => $data['stage'], 'caption' => $data['caption'] ?? null,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored); // don't leave files without a database row

            throw $e;
        }

        $count = count($data['images']);

        return $this->bookingDetail($booking)->additional(['message' => $count === 1 ? 'Photo added.' : "{$count} photos added."]);
    }

    /** The provider's one answer to a problem the resident reported, with optional photos. */
    public function answerReport(Request $request, Booking $booking, BookingCompletion $completion): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate([
            'answer' => ['required', 'string', 'min:10', 'max:2000'],
            ...self::photoRules(),
        ], [
            'answer.required' => 'Write your side of the story.',
            'answer.min' => 'Please explain in a bit more detail (at least 10 characters).',
            ...self::photoMessages(),
        ]);

        $completion->answer($booking, $request->user(), trim($data['answer']), $request->file('images', []));

        return $this->bookingDetail($booking)
            ->additional(['message' => 'Your answer was sent. LingkodHub will read both sides before deciding.']);
    }

    public function deletePhoto(Request $request, Booking $booking, BookingImage $image): BookingResource
    {
        $this->ensureOwn($request, $booking);
        abort_unless($image->booking_id === $booking->id && $image->uploaded_by === $request->user()->id
            && in_array($image->stage, BookingImage::WORK_STAGES, true), 404);
        abort_unless($booking->status === Booking::STATUS_IN_PROGRESS, 409, 'Photos can only be removed while the job is in progress.');

        $path = $image->getRawOriginal('image_path');
        $image->delete();
        Storage::disk('local')->delete($path);

        return $this->bookingDetail($booking)->additional(['message' => 'Photo removed.']);
    }

    public function cancel(Request $request, Booking $booking): BookingResource
    {
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Please tell the resident why you need to cancel.'],
        )['reason'];

        return $this->transition($request, $booking, Booking::UPCOMING_STATUSES, Booking::STATUS_CANCELLED,
            'Booking cancelled.', $reason, function (Booking $locked) {
                // Recorded on the provider's record when it is inside 24 hours of the job.
                $locked->cancelled_by = 'provider';
                $locked->late_cancellation = $locked->isLateToCancel();
            });
    }

    /** Ask the resident to move an accepted job to another date/time. */
    public function reschedule(Request $request, Booking $booking, Rescheduling $rescheduling): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate(ResidentBookingController::newTimeRules(), [
            'date.required' => 'Choose the new date.',
            'time.required' => 'Choose the new time.',
        ]);
        $reason = isset($data['reason']) ? (trim($data['reason']) ?: null) : null;
        $rescheduling->request($booking, $request->user(), 'provider', $data['date'], $data['time'], $reason);

        return $this->bookingDetail($booking)->additional(['message' => 'New time sent. The resident will accept or decline it.']);
    }

    public function respondToReschedule(Request $request, Booking $booking, Rescheduling $rescheduling): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $accept = $data['decision'] === 'accept';
        $rescheduling->respond($booking, 'provider', $accept, isset($data['note']) ? (trim($data['note']) ?: null) : null);

        return $this->bookingDetail($booking)->additional(['message' => $accept ? 'New time accepted.' : 'New time declined. The booking stays as it was.']);
    }

    public function withdrawReschedule(Request $request, Booking $booking, Rescheduling $rescheduling): BookingResource
    {
        $this->ensureOwn($request, $booking);
        $rescheduling->withdraw($booking, 'provider');

        return $this->bookingDetail($booking)->additional(['message' => 'Request withdrawn.']);
    }

    private const MAX_WORK_PHOTOS = 20;

    private ?int $providerId = null;

    /**
     * Moves a booking from one of $from to $to inside a transaction with the row locked,
     * so two clicks (or two people) can't change it at the same time.
     */
    private function transition(
        Request $request, Booking $booking, array $from, string $to, string $message,
        ?string $reason = null, ?Closure $check = null, ?string $remarks = null,
    ): BookingResource {
        $this->ensureOwn($request, $booking);

        $refundDue = DB::transaction(function () use ($request, $booking, $from, $to, $reason, $check, $remarks) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            abort_unless(in_array($locked->status, $from, true), 409,
                "This booking can't be changed any more (it is {$locked->status}).");

            if ($check) {
                $check($locked);
            }
            if ($reason !== null) {
                $locked->cancel_reason = $reason;
            }
            $locked->changeStatus($to, $request->user(), $remarks ?? $reason);

            return in_array($to, Booking::CLOSED_STATUSES, true) ? $this->payments->bookingClosed($locked) : null;
        });

        // Tell the resident (after the change is saved).
        BookingNotification::send($booking->refresh(), match ($to) {
            Booking::STATUS_CONFIRMED => BookingNotification::ACCEPTED,
            Booking::STATUS_DECLINED => BookingNotification::DECLINED,
            Booking::STATUS_IN_PROGRESS => BookingNotification::STARTED,
            Booking::STATUS_FOR_CONFIRMATION => BookingNotification::COMPLETED,
            Booking::STATUS_CANCELLED => BookingNotification::CANCELLED_BY_PROVIDER,
        }, $reason);
        $this->payments->notifyRefundDue($refundDue);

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
