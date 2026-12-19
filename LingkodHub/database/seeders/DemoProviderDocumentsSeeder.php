<?php

namespace Database\Seeders;

use App\Models\ProviderProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Sample ID (front and back) and selfie for the demo provider, so it looks like a provider who registered and was
 * checked by an admin. The pictures are generated drawings stamped "SAMPLE – DEMO DATA" (no real person or ID),
 * kept in database/seeders/data/demo and copied to the private disk like real uploads.
 * Needs DemoUserSeeder first. Safe to run again: nothing is added twice.
 */
class DemoProviderDocumentsSeeder extends Seeder
{
    private const FILES = [
        'provider-ids/demo-sample-id-front.jpg' => 'sample-id-front.jpg',
        'provider-ids/demo-sample-id-back.jpg' => 'sample-id-back.jpg',
        'provider-selfies/demo-sample-selfie.jpg' => 'sample-selfie.jpg',
    ];

    public function run(): void
    {
        $provider = ProviderProfile::whereHas('user', fn ($q) => $q->where('email', 'provider@demo.com'))->first();
        if (! $provider) {
            return;
        }

        foreach (self::FILES as $path => $file) {
            if (! Storage::disk('local')->exists($path)) {
                Storage::disk('local')->put($path, file_get_contents(database_path("seeders/data/demo/{$file}")));
            }
        }

        $provider->governmentIds()->firstOrCreate(['front_image' => 'provider-ids/demo-sample-id-front.jpg'], [
            'id_type' => 'national-id',
            'back_image' => 'provider-ids/demo-sample-id-back.jpg',
            'review_status' => 'approved',
        ]);
        $provider->faceVerifications()->firstOrCreate(['selfie_image' => 'provider-selfies/demo-sample-selfie.jpg'], [
            'verification_result' => 'passed',
            'verified_at' => now(),
            'admin_review_notes' => 'Demo account: sample files, not a real person.',
        ]);
    }
}
