<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProviderProfile extends Model
{
    protected $fillable = [
        'user_id', 'business_name', 'business_phone', 'barangay_id', 'address', 'postal_code',
        'bio', 'introduction', 'logo', 'experience_years', 'is_verified', 'verification_status',
    ];

    protected function casts(): array
    {
        return [
            'average_rating' => 'decimal:2',
            'is_verified' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function providerServices(): HasMany
    {
        return $this->hasMany(ProviderService::class, 'provider_id');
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

    public function faceVerifications(): HasMany
    {
        return $this->hasMany(FaceVerification::class, 'provider_id');
    }
}
