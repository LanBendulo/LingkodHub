<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Platform settings stored as key/value pairs, e.g. platform_fee. */
class Setting extends Model
{
    const CREATED_AT = null;

    protected $fillable = ['key', 'value'];

    /** Keys for the payment settings an admin can change. */
    public const PAYMENT_KEYS = ['platform_fee', 'gcash_account_name', 'gcash_number', 'maya_account_name', 'maya_number'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    /** Saves a setting; null or '' removes it. */
    public static function put(string $key, mixed $value): void
    {
        if ($value === null || $value === '') {
            static::query()->where('key', $key)->delete();

            return;
        }
        static::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }

    /** The flat fee added to every booking (paid by the resident). */
    public static function platformFee(): float
    {
        return round((float) static::get('platform_fee', 0), 2);
    }

    /**
     * How residents can pay. Cash always works; GCash and Maya only once an admin
     * has entered LingkodHub's account for them.
     *
     * @return array<string, array{method: string, label: string, enabled: bool, accountName: ?string, accountNumber: ?string}>
     */
    public static function paymentMethods(): array
    {
        $values = static::query()->whereIn('key', self::PAYMENT_KEYS)->pluck('value', 'key');

        return collect(Payment::METHODS)->mapWithKeys(function (string $method) use ($values) {
            $name = $method === 'cash' ? null : ($values["{$method}_account_name"] ?? null);
            $number = $method === 'cash' ? null : ($values["{$method}_number"] ?? null);

            return [$method => [
                'method' => $method,
                'label' => Payment::METHOD_LABELS[$method],
                'enabled' => $method === 'cash' || ($name && $number),
                'accountName' => $name,
                'accountNumber' => $number,
            ]];
        })->all();
    }
}
