<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderAvailability extends Model
{
    protected $table = 'provider_availability';

    protected $fillable = ['provider_id', 'day_of_week', 'start_time', 'end_time', 'is_available'];

    protected function casts(): array
    {
        return ['is_available' => 'boolean'];
    }
}
