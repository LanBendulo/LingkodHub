<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\BookingDispute;

/** Validation for the optional photos sent with a problem report or the provider's answer to one. */
trait ReportPhotos
{
    protected static function photoRules(): array
    {
        return [
            'images' => ['nullable', 'array', 'max:'.BookingDispute::MAX_PHOTOS],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    protected static function photoMessages(): array
    {
        return [
            'images.max' => 'You can add up to '.BookingDispute::MAX_PHOTOS.' photos.',
            'images.*.max' => 'Each photo must be 5 MB or smaller.',
            'images.*.image' => 'Photos must be images (JPG, PNG or WebP).',
            'images.*.mimes' => 'Photos must be images (JPG, PNG or WebP).',
        ];
    }
}
