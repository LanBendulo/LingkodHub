<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;

/**
 * Loads the 4 categories and 32 services from data/service_catalog.json
 * (exported from the frontend's src/data/servicesData.js).
 * Services admins add from provider suggestions live only in the database and are left alone.
 * Safe to run more than once: rows are matched by slug / name and updated.
 */
class ServiceCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = json_decode(file_get_contents(__DIR__.'/data/service_catalog.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($catalog as $categoryData) {
            $services = $categoryData['services'];
            unset($categoryData['services']);

            $category = ServiceCategory::updateOrCreate(['slug' => $categoryData['slug']], $categoryData);

            foreach ($services as $serviceData) {
                $category->services()->updateOrCreate(['name' => $serviceData['name']], $serviceData);
            }
        }
    }
}
