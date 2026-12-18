<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A price change or repair quote split into labour and parts, so the resident sees what they approve:
 * proposed_price = labor_price + the parts (each: name, quantity, unit price).
 * Proposals made before have no breakdown (both null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_adjustments', function (Blueprint $table) {
            $table->decimal('labor_price', 10, 2)->nullable()->after('proposed_price');
            $table->json('parts')->nullable()->after('labor_price');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE price_adjustments ADD CONSTRAINT price_adjustments_labor_check CHECK (labor_price IS NULL OR labor_price >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE price_adjustments DROP CONSTRAINT IF EXISTS price_adjustments_labor_check');
        }
        Schema::table('price_adjustments', fn (Blueprint $table) => $table->dropColumn(['labor_price', 'parts']));
    }
};
