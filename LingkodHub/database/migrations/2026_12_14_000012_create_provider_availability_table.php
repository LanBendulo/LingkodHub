<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_availability', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->index()->constrained('provider_profiles')->cascadeOnDelete();
            $table->smallInteger('day_of_week'); // 0 = Sunday ... 6 = Saturday
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_available')->default(true);
            $table->timestamps();
        });

        // CHECK constraints (PostgreSQL). SQLite cannot add them after CREATE TABLE.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_availability ADD CONSTRAINT provider_availability_day_of_week_check CHECK (day_of_week BETWEEN 0 AND 6)');
            DB::statement('ALTER TABLE provider_availability ADD CONSTRAINT provider_availability_time_range_check CHECK (end_time > start_time)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_availability');
    }
};
