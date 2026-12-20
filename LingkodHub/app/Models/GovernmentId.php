<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Images are stored on the private "local" disk; never expose the paths publicly.
 * check_* columns hold the automatic ID check (App\Services\IdChecks): advice for the admin, never a decision.
 */
class GovernmentId extends Model
{
    public const RISK_CLEAR = 'clear';    // nothing found

    public const RISK_REVIEW = 'review';  // something to look at closely

    public const RISK_HIGH = 'high';      // strong sign of a reused, edited or fake ID

    protected $fillable = ['provider_id', 'id_type', 'front_image', 'back_image', 'review_status'];

    protected $hidden = ['front_image', 'back_image', 'front_sha256', 'back_sha256', 'front_dhash', 'back_dhash'];

    protected function casts(): array
    {
        return [
            'check_result' => 'array',
            'checked_at' => 'datetime',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }
}
