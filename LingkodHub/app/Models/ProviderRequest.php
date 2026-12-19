<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a provider asked LingkodHub to change: their business name, or a new service for the catalogue.
 *
 * details for a name change: {currentName, requestedName}.
 * details for a new service: {categoryId, name, description, pricing (job|unit|quote), priceUnit, price,
 * durationFrom, durationTo} where price is the provider's own price (or inspection fee) and durations are minutes.
 */
class ProviderRequest extends Model
{
    public const TYPE_NAME = 'business_name';

    public const TYPE_SERVICE = 'new_service';

    public const TYPES = [self::TYPE_NAME, self::TYPE_SERVICE];

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** After an approved name change, the provider waits this long before asking for another. */
    public const NAME_WAIT_DAYS = 30;

    /** The public page shows "formerly ..." for this long after a name change. */
    public const FORMERLY_DAYS = 90;

    /** Suggested services a provider can have waiting at the same time. */
    public const MAX_OPEN_SERVICES = 3;

    /** Choices for how long a suggested service takes, in minutes. */
    public const DURATIONS = [15, 20, 30, 45, 60, 90, 120, 180, 240, 300, 360, 480];

    public const PRICING_TYPES = ['job', 'unit', 'quote'];

    protected $fillable = [
        'provider_id', 'type', 'status', 'details', 'reason', 'admin_note', 'decided_by', 'decided_at', 'service_id',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** A short name for the request, used in notifications and logs. */
    public function title(): string
    {
        return $this->type === self::TYPE_NAME
            ? 'the business name "'.($this->details['requestedName'] ?? '').'"'
            : 'the service "'.($this->details['name'] ?? '').'"';
    }

    public function toData(bool $forAdmin = false): array
    {
        $details = $this->details ?? [];
        if ($this->type === self::TYPE_SERVICE) {
            $details['category'] = ServiceCategory::find($details['categoryId'] ?? null)?->name;
            $details['duration'] = Service::durationLabel((int) ($details['durationFrom'] ?? 0), (int) ($details['durationTo'] ?? 0));
        }

        $data = [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'details' => $details,
            'reason' => $this->reason,
            'adminNote' => $this->admin_note,
            'createdAt' => $this->created_at?->toIso8601String(),
            'decidedAt' => $this->decided_at?->toIso8601String(),
            'service' => $this->service_id ? ['id' => $this->service_id, 'name' => $this->service?->name] : null,
        ];

        if ($forAdmin) {
            $provider = $this->provider;
            $data['provider'] = $provider ? [
                'id' => $provider->id,
                'businessName' => $provider->business_name,
                'ownerName' => trim(($provider->user?->first_name ?? '').' '.($provider->user?->last_name ?? '')),
                'email' => $provider->user?->email,
                'averageRating' => (float) $provider->average_rating,
                'totalReviews' => (int) $provider->total_reviews,
                'previousName' => $provider->previous_business_name,
                'nameChangedAt' => $provider->business_name_changed_at?->toIso8601String(),
            ] : null;
            $data['decidedBy'] = $this->decidedBy ? trim($this->decidedBy->first_name.' '.$this->decidedBy->last_name) : null;
        }

        return $data;
    }
}
