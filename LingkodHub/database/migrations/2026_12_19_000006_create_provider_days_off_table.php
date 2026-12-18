<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whole days a provider doesn't work (holidays, leave, sick days), on top of their weekly hours:
 * from start_date to end_date, both included. The reason is for the provider only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_days_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reason', 100)->nullable();
            $table->timestamps();
            $table->index(['provider_id', 'end_date']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_days_off ADD CONSTRAINT provider_days_off_range_check CHECK (end_date >= start_date)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_days_off');
    }
};
