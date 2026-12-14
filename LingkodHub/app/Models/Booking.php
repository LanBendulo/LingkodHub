<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_IN_PROGRESS = 'in-progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_DECLINED = 'declined';

    /** The provider has committed to these jobs: they occupy the time slot. */
    public const BUSY_STATUSES = [self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS];

    /** Once the provider has accepted, both sides can see each other's contact details. */
    public const CONTACT_STATUSES = [self::STATUS_CONFIRMED, 'scheduled', self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED];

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

    /** Bookings for any of this provider's services. */
    public function scopeForProvider(Builder $query, int $providerId): void
    {
        $query->whereHas('providerService', fn ($q) => $q->where('provider_id', $providerId));
    }

    public function contactVisible(): bool
    {
        return in_array($this->status, self::CONTACT_STATUSES, true);
    }

    /** Changes the status and records who did it (and why) in the booking's history. */
    public function changeStatus(string $status, User $by, ?string $remarks = null): void
    {
        $this->status = $status;
        $this->save();

        $this->history()->create(['status' => $status, 'remarks' => $remarks, 'changed_by' => $by->id]);
    }

    /** Booking reference shown to people, e.g. BK-000042. */
    public function reference(): string
    {
        return 'BK-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
