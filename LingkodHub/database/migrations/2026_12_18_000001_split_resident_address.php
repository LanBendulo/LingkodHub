<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Residents' house number and street kept apart (as on the registration and booking forms), so their saved
 * address can be filled into a new booking. `address` stays as the two joined, kept in step by the model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resident_profiles', function (Blueprint $table) {
            $table->string('house_no', 50)->nullable()->after('barangay_id');
            $table->string('street', 150)->nullable()->after('house_no');
        });

        // Registration saved "house_no street", so the first word is the house number.
        DB::table('resident_profiles')->orderBy('id')->each(function ($row) {
            $parts = preg_split('/\s+/', trim((string) $row->address), 2);
            DB::table('resident_profiles')->where('id', $row->id)->update([
                'house_no' => count($parts) === 2 ? $parts[0] : null,
                'street' => count($parts) === 2 ? $parts[1] : ($parts[0] ?: null),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('resident_profiles', function (Blueprint $table) {
            $table->dropColumn(['house_no', 'street']);
        });
    }
};
