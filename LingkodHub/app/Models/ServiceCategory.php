<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceCategory extends Model
{
    protected $fillable = ['slug', 'name', 'icon', 'color', 'description'];

    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'category_id');
    }
}
