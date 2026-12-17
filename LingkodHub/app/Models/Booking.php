<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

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

    /** The provider has committed to these jobs: they occupy the time slot. */
    public const BUSY_STATUSES = [self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS];

    /** Once the provider has accepted, both sides can see each other's contact details. */
    public const CONTACT_STATUSES = [self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED];

    /** The job will not happen. */
    public const CLOSED_STATUSES = [self::STATUS_CANCELLED, self::STATUS_DECLINED, self::STATUS_EXPIRED, self::STATUS_NO_SHOW];

    public const ALL_STATUSES = [
        self::STATUS_PENDING, self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED,
        self::STATUS_CANCELLED, self::STATUS_DECLINED, self::STATUS_EXPIRED, self::STATUS_NO_SHOW,
    ];

    /** Accepted jobs that have not started yet. */
    public const UPCOMING_STATUSES = [self::STATUS_CONFIRMED, 'scheduled'];

    /** E-wallet payments can be sent once the provider has accepted (so declined requests never need a refund). */
    public const PAYABLE_STATUSES = [self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED];

    /** Residents and providers can keep messaging for this many days after a job is completed. */
    public const MESSAGING_DAYS_AFTER_COMPLETION = 7;

    /** Davao City time, used for "today" when checking booking dates. */
    public const TIMEZONE = 'Asia/Manila';

    protected $fillable = [
        'resident_id', 'provider_service_id', 'barangay_id', 'booking_date', 'booking_time', 'address',
        'latitude', 'longitude', 'platform_fee', 'total_amount', 'notes', 'status', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'booking_date' => 'date:Y-m-d',
            'platform_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'response_reminder_sent_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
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

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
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

    /** Bookings for any of this provider's services. */
    public function scopeForProvider(Builder $query, int $providerId): void
    {
        $query->whereHas('providerService', fn ($q) => $q->where('provider_id', $providerId));
    }

    public function contactVisible(): bool
    {
        return in_array($this->status, self::CONTACT_STATUSES, true);
    }

    /** Changes the status and records who did it (and why) in the booking's history. $by is null when LingkodHub did it. */
    public function changeStatus(string $status, ?User $by, ?string $remarks = null): void
    {
        $this->status = $status;
        $this->save();

        $this->history()->create(['status' => $status, 'remarks' => $remarks, 'changed_by' => $by?->id]);
    }

    /** The appointment as a moment in Davao City time. */
    public function scheduledAt(): Carbon
    {
        return Carbon::parse($this->booking_date->format('Y-m-d').' '.$this->booking_time, self::TIMEZONE);
    }

    /** Booking reference shown to people, e.g. BK-000042. */
    public function reference(): string
    {
        return 'BK-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
