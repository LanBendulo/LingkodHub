<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-unit pricing: some services are priced per item (per aircon, per outlet, ...) and the resident
 * picks how many when booking. Services with no price_unit stay priced per job.
 * Bookings keep a snapshot of the quantity, the price per unit and the unit name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('price_unit', 30)->nullable()->after('max_price'); // singular, e.g. "aircon"; null = per job
            $table->unsignedSmallInteger('max_quantity')->nullable()->after('price_unit');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedSmallInteger('quantity')->default(1)->after('platform_fee');
            $table->decimal('unit_price', 10, 2)->nullable()->after('quantity'); // provider's price per unit (or per job) when booked
            $table->string('price_unit', 30)->nullable()->after('unit_price');
        });

        // Existing bookings were all one job at the price then.
        DB::table('bookings')->update(['unit_price' => DB::raw('total_amount - platform_fee')]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_quantity_check CHECK (quantity >= 1)');
            DB::statement('ALTER TABLE services ADD CONSTRAINT services_max_quantity_check CHECK (max_quantity IS NULL OR max_quantity >= 1)');
        }

        // Units for the services already in the database, from the catalog file.
        $catalog = json_decode(file_get_contents(database_path('seeders/data/service_catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($catalog as $category) {
            foreach ($category['services'] as $service) {
                DB::table('services')->where('name', $service['name'])->update([
                    'price_unit' => $service['price_unit'] ?? null,
                    'max_quantity' => $service['max_quantity'] ?? null,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE bookings DROP CONSTRAINT IF EXISTS bookings_quantity_check');
            DB::statement('ALTER TABLE services DROP CONSTRAINT IF EXISTS services_max_quantity_check');
        }
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['quantity', 'unit_price', 'price_unit']));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['price_unit', 'max_quantity']));
    }
};
