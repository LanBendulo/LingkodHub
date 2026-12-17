<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payout to a provider, or a fee remittance from one (see ProviderBalance). */
class ProviderSettlement extends Model
{
    public const PAYOUT = 'payout';

    public const REMITTANCE = 'remittance';

    public const METHODS = ['cash', 'gcash', 'maya', 'bank'];

    protected $fillable = ['provider_id', 'direction', 'amount', 'method', 'reference', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
