<?php

namespace Database\Seeders;

use App\Models\Barangay;
use Illuminate\Database\Seeder;

/**
 * Loads Davao City barangays from data/davao_city_barangays.json
 * (exported from the frontend's src/data/davaoCityBarangays.js).
 * That list repeats some names under different districts; the first
 * occurrence is kept, matching how the registration page resolves them.
 * Safe to run more than once.
 */
class BarangaySeeder extends Seeder
{
    public function run(): void
    {
        $barangays = json_decode(file_get_contents(__DIR__.'/data/davao_city_barangays.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($barangays as $barangay) {
            Barangay::updateOrCreate(['name' => $barangay['name']], $barangay);
        }
    }
}
