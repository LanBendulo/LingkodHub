<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->foreignId('service_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('price', 10, 2);
            $table->text('experience')->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            // Also serves as the index for provider_id (leading column).
            $table->unique(['provider_id', 'service_id']);
        });

        // CHECK constraints (PostgreSQL). SQLite cannot add them after CREATE TABLE.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_services ADD CONSTRAINT provider_services_price_check CHECK (price >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_services');
    }
};
