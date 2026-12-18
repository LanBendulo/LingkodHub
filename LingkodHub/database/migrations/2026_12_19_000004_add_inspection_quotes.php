<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inspection then quote: for repairs whose cause is unknown until someone looks, the resident books an
 * inspection (the provider's inspection fee). On site the provider sends a quote for the whole job,
 * which the resident accepts (the fee is part of it) or declines (they pay the fee only).
 *
 * - services.inspection_min_price / inspection_max_price: the range a provider's inspection fee must be in.
 *   Set only for quote-based services; min_price / max_price stay the usual price of the repair itself.
 * - bookings.quote_based: booked as an inspection (snapshot, so later catalog changes don't change it).
 * - price_adjustments.kind: 'quote' (the price for the job after an inspection) or 'change' (extra work).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('inspection_min_price', 10, 2)->nullable()->after('max_price');
            $table->decimal('inspection_max_price', 10, 2)->nullable()->after('inspection_min_price');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->boolean('quote_based')->default(false)->after('price_unit');
        });

        Schema::table('price_adjustments', function (Blueprint $table) {
            $table->string('kind', 10)->default('change')->after('booking_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE services ADD CONSTRAINT services_inspection_range_check
                CHECK (inspection_min_price IS NULL OR (inspection_max_price IS NOT NULL AND inspection_min_price <= inspection_max_price))');
            DB::statement("ALTER TABLE price_adjustments ADD CONSTRAINT price_adjustments_kind_check CHECK (kind IN ('change', 'quote'))");
        }

        // Inspection fee ranges for the services already in the database, from the catalog file.
        $catalog = json_decode(file_get_contents(database_path('seeders/data/service_catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($catalog as $category) {
            foreach ($category['services'] as $service) {
                if (! isset($service['inspection_min_price'])) {
                    continue;
                }
                $id = DB::table('services')->where('name', $service['name'])->value('id');
                if (! $id) {
                    continue;
                }
                $min = $service['inspection_min_price'];
                $max = $service['inspection_max_price'];
                DB::table('services')->where('id', $id)->update(['inspection_min_price' => $min, 'inspection_max_price' => $max]);

                // Providers' prices for these services become their inspection fee: keep them inside the new range.
                DB::table('provider_services')->where('service_id', $id)->where('price', '>', $max)->update(['price' => $max]);
                DB::table('provider_services')->where('service_id', $id)->where('price', '<', $min)->update(['price' => $min]);
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE services DROP CONSTRAINT IF EXISTS services_inspection_range_check');
            DB::statement('ALTER TABLE price_adjustments DROP CONSTRAINT IF EXISTS price_adjustments_kind_check');
        }
        Schema::table('price_adjustments', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('quote_based'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['inspection_min_price', 'inspection_max_price']));
    }
};
