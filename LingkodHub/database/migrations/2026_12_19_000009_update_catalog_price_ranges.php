<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Price ranges checked against published Davao and Philippine rates (December 2026; sources in
 * docs/PRICE_SOURCES.md). Copies min, typical (base) and max prices from service_catalog.json to the
 * services table. Providers' own prices are left as they are: one outside the new range is flagged on their
 * Services & Prices page and has to be brought inside it the next time they change it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $catalog = json_decode(file_get_contents(database_path('seeders/data/service_catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($catalog as $category) {
            foreach ($category['services'] as $service) {
                DB::table('services')->where('name', $service['name'])->update([
                    'min_price' => $service['min_price'],
                    'max_price' => $service['max_price'],
                    'base_price' => $service['base_price'],
                ]);
            }
        }
    }

    public function down(): void
    {
        // The old ranges were placeholders; they are in git history (service_catalog.json) if ever needed.
    }
};
