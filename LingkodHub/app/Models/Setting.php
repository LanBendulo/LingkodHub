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

    /** Booking rules an admin can change, with the allowed range in hours. */
    public const HOUR_RULES = [
        'late_cancel_hours' => ['min' => 1, 'max' => 72, 'default' => Booking::LATE_CANCEL_HOURS],
        'confirm_within_hours' => ['min' => 12, 'max' => 168, 'default' => Booking::CONFIRM_WITHIN_HOURS],
    ];

    /** All settings are read once per request (booking lists ask for the rules once per booking). */
    private const CACHE = 'lingkodhub.settings';

    /** @return array<string, string> */
    private static function values(): array
    {
        $app = app();
        if (! $app->bound(self::CACHE)) {
            $app->instance(self::CACHE, static::query()->pluck('value', 'key')->all());
        }

        return $app->make(self::CACHE);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::values()[$key] ?? $default;
    }

    /** Saves a setting; null or '' removes it. */
    public static function put(string $key, mixed $value): void
    {
        app()->forgetInstance(self::CACHE);
        if ($value === null || $value === '') {
            static::query()->where('key', $key)->delete();

            return;
        }
        static::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }

    /** Cancelling an accepted job less than this many hours before it starts counts as a late cancellation. */
    public static function lateCancelHours(): int
    {
        return static::hours('late_cancel_hours');
    }

    /** A job marked done is confirmed automatically if the resident has not answered within this many hours. */
    public static function confirmWithinHours(): int
    {
        return static::hours('confirm_within_hours');
    }

    /** Whether new providers can register (existing ones are not affected). */
    public static function providerSignupsOpen(): bool
    {
        return static::get('provider_signups_open', '1') !== '0';
    }

    /** @return array{lateCancelHours: int, confirmWithinHours: int, providerSignupsOpen: bool} */
    public static function bookingRules(): array
    {
        return [
            'lateCancelHours' => static::lateCancelHours(),
            'confirmWithinHours' => static::confirmWithinHours(),
            'providerSignupsOpen' => static::providerSignupsOpen(),
        ];
    }

    private static function hours(string $key): int
    {
        $rule = self::HOUR_RULES[$key];
        $value = (int) static::get($key, $rule['default']);

        return max($rule['min'], min($rule['max'], $value));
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
        $values = static::values();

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
