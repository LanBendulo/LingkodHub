<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProviderProfile extends Model
{
    protected $fillable = [
        'user_id', 'business_name', 'business_phone', 'barangay_id', 'address', 'postal_code',
        'bio', 'introduction', 'logo', 'experience_years', 'is_verified', 'verification_status',
        'previous_business_name', 'business_name_changed_at', 'id_check_consent_at',
    ];

    protected function casts(): array
    {
        return [
            'average_rating' => 'decimal:2',
            'is_verified' => 'boolean',
            'business_name_changed_at' => 'datetime',
            'id_check_consent_at' => 'datetime',
        ];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ProviderRequest::class, 'provider_id');
    }

    /** The old business name, while it is still shown as "formerly ..." (ProviderRequest::FORMERLY_DAYS). */
    public function formerName(): ?string
    {
        return $this->previous_business_name && $this->business_name_changed_at
            && $this->business_name_changed_at->gt(now()->subDays(ProviderRequest::FORMERLY_DAYS))
            ? $this->previous_business_name : null;
    }

    /** Includes archived accounts, so their past bookings, reviews and chats still show who they were. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function providerServices(): HasMany
    {
        return $this->hasMany(ProviderService::class, 'provider_id');
    }

    /** Services residents can book: offered by the provider and still active in the catalogue. */
    public function bookableServices(): HasMany
    {
        return $this->providerServices()
            ->where('provider_services.is_available', true)
            ->whereHas('service', fn ($q) => $q->where('is_active', true));
    }

    public function bookings(): HasManyThrough
    {
        return $this->hasManyThrough(Booking::class, ProviderService::class, 'provider_id', 'provider_service_id');
    }

    /** Accepted jobs this provider cancelled less than 24 hours before they were due. */
    public function lateCancellationCount(): int
    {
        return $this->bookings()->where('bookings.late_cancellation', true)->where('bookings.cancelled_by', 'provider')->count();
    }

    public function availability(): HasMany
    {
        return $this->hasMany(ProviderAvailability::class, 'provider_id');
    }

    /** Whole days off (holidays, leave), on top of the weekly hours. */
    public function daysOff(): HasMany
    {
        return $this->hasMany(ProviderDayOff::class, 'provider_id')->orderBy('start_date');
    }

    /**
     * Providers residents may find and book: approved by an admin, owner account
     * active (not suspended or archived), and offering at least one bookable service.
     */
    public function scopeListed(Builder $query): void
    {
        $query->where('verification_status', 'approved')
            // user() includes archived accounts (for old bookings), so leave those out here.
            ->whereHas('user', fn ($q) => $q->where('status', 'active')->whereNull('users.deleted_at'))
            ->whereHas('bookableServices');
    }

    /** Recalculates average_rating and total_reviews from this provider's reviews. */
    public function refreshRating(): void
    {
        $stats = Review::query()->forProvider($this->id)
            ->toBase()
            ->selectRaw('count(*) as total, avg(rating) as average')
            ->first();

        $this->forceFill([
            'total_reviews' => (int) $stats->total,
            'average_rating' => round((float) ($stats->average ?? 0), 2),
        ])->save();
    }

    public function serviceAreas(): BelongsToMany
    {
        return $this->belongsToMany(Barangay::class, 'provider_service_areas', 'provider_id', 'barangay_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(ProviderApplication::class, 'provider_id');
    }

    public function latestApplication(): HasOne
    {
        return $this->hasOne(ProviderApplication::class, 'provider_id')->latestOfMany('submitted_at');
    }

    public function governmentIds(): HasMany
    {
        return $this->hasMany(GovernmentId::class, 'provider_id');
    }

    /** The newest ID, for the result of its automatic check in admin lists. */
    public function latestGovernmentId(): HasOne
    {
        return $this->hasOne(GovernmentId::class, 'provider_id')->latestOfMany();
    }

    public function faceVerifications(): HasMany
    {
        return $this->hasMany(FaceVerification::class, 'provider_id');
    }
}
