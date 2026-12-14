<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Platform settings stored as key/value pairs, e.g. platform_fee. */
class Setting extends Model
{
    const CREATED_AT = null;

    protected $fillable = ['key', 'value'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }
}
