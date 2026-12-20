<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Booking extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_IN_PROGRESS = 'in-progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_EXPIRED = 'expired';     // the provider never answered before the appointment time
    public const STATUS_NO_SHOW = 'no-show';     // accepted, but never started
    public const STATUS_FOR_CONFIRMATION = 'for-confirmation'; // the provider marked it done; waiting for the resident
    public const STATUS_DISPUTED = 'disputed';   // the resident reported a problem; an admin decides

    /** The provider has committed to these jobs: they occupy the time slot. */
    public const BUSY_STATUSES = [self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS];

    /** Once the provider has accepted, both sides can see each other's contact details. */
    public const CONTACT_STATUSES = [
        self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS, self::STATUS_FOR_CONFIRMATION, self::STATUS_DISPUTED, self::STATUS_COMPLETED,
    ];

    /** The job will not happen. */
    public const CLOSED_STATUSES = [self::STATUS_CANCELLED, self::STATUS_DECLINED, self::STATUS_EXPIRED, self::STATUS_NO_SHOW];

    public const ALL_STATUSES = [
        self::STATUS_PENDING, self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED,
        self::STATUS_CANCELLED, self::STATUS_DECLINED, self::STATUS_EXPIRED, self::STATUS_NO_SHOW,
        self::STATUS_FOR_CONFIRMATION, self::STATUS_DISPUTED,
    ];

    /** Accepted jobs that have not started yet. */
    public const UPCOMING_STATUSES = [self::STATUS_CONFIRMED, 'scheduled'];

    /** E-wallet payments can be sent once the provider has accepted (so declined requests never need a refund). */
    public const PAYABLE_STATUSES = [
        self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS, self::STATUS_FOR_CONFIRMATION, self::STATUS_DISPUTED, self::STATUS_COMPLETED,
    ];

    /** The job has started (or been done), so cash can have changed hands. */
    public const STARTED_STATUSES = [self::STATUS_IN_PROGRESS, self::STATUS_FOR_CONFIRMATION, self::STATUS_DISPUTED, self::STATUS_COMPLETED];

    /** An admin can still cancel these (a disputed booking is closed by resolving the report). */
    public const ACTIVE_STATUSES = [self::STATUS_PENDING, self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS, self::STATUS_FOR_CONFIRMATION];

    /**
     * Default for the auto-confirm rule: without an answer from the resident, a job marked done is confirmed
     * automatically after this many hours. Admins can change it (Setting::confirmWithinHours()).
     */
    public const CONFIRM_WITHIN_HOURS = 48;

    /**
     * Default for the late-cancel rule: cancelling an accepted job less than this many hours before it starts counts
     * as a late cancellation. Admins can change it (Setting::lateCancelHours()).
     */
    public const LATE_CANCEL_HOURS = 24;

    /** Residents and providers can keep messaging for this many days after a job is completed. */
    public const MESSAGING_DAYS_AFTER_COMPLETION = 7;

    /** Davao City time, used for "today" when checking booking dates. */
    public const TIMEZONE = 'Asia/Manila';

    protected $fillable = [
        'resident_id', 'provider_service_id', 'barangay_id', 'booking_date', 'booking_time', 'duration_minutes', 'address',
        'latitude', 'longitude', 'platform_fee', 'quantity', 'unit_price', 'price_unit', 'quote_based', 'total_amount', 'notes', 'status', 'cancel_reason',
        'cancelled_by', 'late_cancellation',
    ];

    /** Every booking keeps the business name it was made under (see providerName()). */
    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            $booking->provider_name ??= ProviderService::with('provider:id,business_name')
                ->find($booking->provider_service_id)?->provider?->business_name;
        });
    }

    /**
     * The business name to show for this booking: the name it was made under. When a provider is renamed,
     * bookings still under way switch to the new name; finished ones (and their receipts) keep the old one.
     */
    public function providerName(): ?string
    {
        return $this->provider_name ?: $this->providerService?->provider?->business_name;
    }

    protected function casts(): array
    {
        return [
            'booking_date' => 'date:Y-m-d',
            'platform_fee' => 'decimal:2',
            'quantity' => 'integer',
            'duration_minutes' => 'integer',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'response_reminder_sent_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
            'started_at' => 'datetime',
            'actual_minutes' => 'integer',
            'marked_done_at' => 'datetime',
            'completed_at' => 'datetime',
            'auto_confirm_at' => 'datetime',
            'late_cancellation' => 'boolean',
            'quote_based' => 'boolean',
        ];
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(ResidentProfile::class, 'resident_id');
    }

    public function providerService(): BelongsTo
    {
        return $this->belongsTo(ProviderService::class);
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /** Partial refunds (the job still counted as done), oldest first. */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    /** The booking's own payment (service price + platform fee). Extra charges are in extraPayments. */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('kind', Payment::KIND_BOOKING));
    }

    /** Payments for price increases made after a GCash/Maya payment was already sent. */
    public function extraPayments(): HasMany
    {
        return $this->hasMany(Payment::class)->where('kind', Payment::KIND_EXTRA)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    public function priceAdjustments(): HasMany
    {
        return $this->hasMany(PriceAdjustment::class)->orderBy('id');
    }

    /**
     * Where the quote of a quote-based booking stands (null for other bookings):
     * 'waiting' (no quote sent yet), 'pending' (sent, waiting for the resident), 'approved' or 'declined'.
     * Uses the loaded priceAdjustments.
     */
    public function quoteStatus(): ?string
    {
        if (! $this->quote_based) {
            return null;
        }
        $quotes = $this->priceAdjustments->where('kind', PriceAdjustment::KIND_QUOTE);
        if ($quotes->contains('status', PriceAdjustment::APPROVED)) {
            return 'approved';
        }
        if ($quotes->contains('status', PriceAdjustment::PENDING)) {
            return 'pending';
        }

        return $quotes->contains('status', PriceAdjustment::DECLINED) ? 'declined' : 'waiting';
    }

    /** A quote-based visit that ends without an accepted quote: the resident pays the inspection fee only. */
    public function isInspectionOnly(): bool
    {
        return $this->quote_based && $this->quoteStatus() !== 'approved';
    }

    public function servicePrice(): float
    {
        return round((float) $this->total_amount - (float) $this->platform_fee, 2);
    }

    /** "3 aircons" for a per-unit booking, null for a job priced as a whole. */
    public function quantityLabel(): ?string
    {
        if (! $this->price_unit) {
            return null;
        }

        return $this->quantity.' '.Str::plural($this->price_unit, (int) $this->quantity);
    }

    public function reschedules(): HasMany
    {
        return $this->hasMany(BookingReschedule::class)->orderBy('id');
    }

    /**
     * When cancelling starts to count as late (null if it never can: the provider has not accepted yet,
     * or the job has started or closed).
     */
    public function lateCancelFrom(): ?Carbon
    {
        return in_array($this->status, self::UPCOMING_STATUSES, true)
            ? $this->scheduledAt()->subHours(Setting::lateCancelHours())
            : null;
    }

    /**
     * Cancelling now would be a late cancellation: the job was accepted and starts within the late-cancel window.
     * Once the appointment time has passed it is not late any more: the provider did not come.
     */
    public function isLateToCancel(): bool
    {
        $from = $this->lateCancelFrom();

        return $from !== null && now()->greaterThanOrEqualTo($from) && now()->lessThan($this->scheduledAt());
    }

    public function dispute(): HasOne
    {
        return $this->hasOne(BookingDispute::class);
    }

    /** Last moment the resident can report a problem with a completed job (null unless completed). */
    public function lateReportUntil(): ?Carbon
    {
        return $this->status === self::STATUS_COMPLETED && $this->completed_at
            ? $this->completed_at->copy()->addDays(BookingDispute::LATE_REPORT_DAYS)
            : null;
    }

    /**
     * When a job marked done will be confirmed automatically (null unless waiting for the resident). The deadline is
     * saved when the job is marked done, so changing the rule later does not move it.
     */
    public function autoConfirmAt(): ?Carbon
    {
        if ($this->status !== self::STATUS_FOR_CONFIRMATION || ! $this->marked_done_at) {
            return null;
        }

        return $this->auto_confirm_at?->copy() ?? $this->marked_done_at->copy()->addHours(Setting::confirmWithinHours());
    }

    public function images(): HasMany
    {
        return $this->hasMany(BookingImage::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /**
     * 'resident' or 'provider' if $user is one of the two people in this booking, otherwise null.
     * Needs providerService.provider and resident (loaded on demand).
     */
    public function participantRole(User $user): ?string
    {
        if ($this->resident?->user_id === $user->id) {
            return 'resident';
        }
        if ($this->providerService?->provider?->user_id === $user->id) {
            return 'provider';
        }

        return null;
    }

    /** The other person in the conversation with $user. */
    public function otherParticipant(User $user): ?User
    {
        return match ($this->participantRole($user)) {
            'resident' => $this->providerService->provider->user,
            'provider' => $this->resident->user,
            default => null,
        };
    }

    /**
     * Why new messages can't be sent, or null if the conversation is open.
     * Open while the booking is active, and for a week after the job is completed.
     */
    public function messagingClosedReason(): ?string
    {
        if (in_array($this->status, self::CLOSED_STATUSES, true)) {
            $what = match ($this->status) {
                self::STATUS_EXPIRED => 'request expired',
                self::STATUS_NO_SHOW => 'job was never started',
                default => "booking was {$this->status}",
            };

            return "This {$what}, so the conversation is closed.";
        }

        if ($this->status === self::STATUS_COMPLETED) {
            $completedAt = $this->history()->where('status', self::STATUS_COMPLETED)->latest('id')->value('created_at')
                ?? $this->updated_at;
            if (now()->greaterThan(Carbon::parse($completedAt)->addDays(self::MESSAGING_DAYS_AFTER_COMPLETION))) {
                return 'Messaging closes '.self::MESSAGING_DAYS_AFTER_COMPLETION.' days after the job is completed.';
            }
        }

        return null;
    }

    /**
     * The bookings $user takes part in on one side of their account: as the resident
     * who booked ('resident') or as the provider doing the job ('provider').
     */
    public function scopeOnSide(Builder $query, User $user, string $side): void
    {
        if ($side === 'provider') {
            $query->forProvider($user->providerProfile?->id ?? 0);
        } else {
            $query->where('resident_id', $user->residentProfile?->id ?? 0);
        }
    }

    /** Bookings for any of this provider's services. */
    public function scopeForProvider(Builder $query, int $providerId): void
    {
        $query->whereHas('providerService', fn ($q) => $q->where('provider_id', $providerId));
    }

    public function contactVisible(): bool
    {
        return in_array($this->status, self::CONTACT_STATUSES, true);
    }

    /**
     * The provider sees the resident's full name and street address: while the request
     * waits for an answer (to judge the distance before accepting) and once accepted.
     * The resident's phone number still waits for contactVisible().
     */
    public function residentDetailsVisible(): bool
    {
        return $this->status === self::STATUS_PENDING || $this->contactVisible();
    }

    /** Changes the status and records who did it (and why) in the booking's history. $by is null when LingkodHub did it. */
    public function changeStatus(string $status, ?User $by, ?string $remarks = null): void
    {
        $this->status = $status;
        // Real job time: from Start to Mark as done.
        if ($status === self::STATUS_IN_PROGRESS) {
            $this->started_at ??= now();
        }
        if ($status === self::STATUS_FOR_CONFIRMATION && $this->started_at) {
            $this->actual_minutes = max(0, (int) $this->started_at->diffInMinutes($this->marked_done_at ?? now()));
        }
        if ($status === self::STATUS_COMPLETED) {
            $this->completed_at ??= now();
        }
        $this->save();

        $this->history()->create(['status' => $status, 'remarks' => $remarks, 'changed_by' => $by?->id]);

        // A new date/time only makes sense for a job that has not started: close any open request.
        if (! in_array($status, self::UPCOMING_STATUSES, true)) {
            $this->reschedules()->where('status', BookingReschedule::PENDING)->update([
                'status' => BookingReschedule::EXPIRED,
                'response_note' => $status === self::STATUS_IN_PROGRESS ? 'The job started.' : "The booking was {$status}.",
                'responded_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** The appointment as a moment in Davao City time. */
    public function scheduledAt(): Carbon
    {
        return Carbon::parse($this->booking_date->format('Y-m-d').' '.$this->booking_time, self::TIMEZONE);
    }

    /** When the job is expected to end (it keeps the provider busy until then, plus travel time). */
    public function endsAt(): Carbon
    {
        return $this->scheduledAt()->addMinutes($this->duration_minutes ?: 60);
    }

    /** Booking reference shown to people, e.g. BK-000042. */
    public function reference(): string
    {
        return 'BK-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
