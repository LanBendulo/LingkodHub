<?php

use Database\Seeders\BarangaySeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Replaces the old barangay list (165 names, some repeated under the wrong districts, 46 missing,
 * some not barangays) with the official 182 barangays of Davao City. See BarangaySeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new BarangaySeeder)->run();
    }

    public function down(): void
    {
        // Data fix only: the corrected list is kept.
    }
};
