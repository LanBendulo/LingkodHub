<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->index()->constrained('service_categories')->restrictOnDelete();
            $table->string('name', 150);
            $table->text('description');
            $table->decimal('base_price', 10, 2);
            // Typical market range shown to residents. The average is computed from provider_services.price.
            $table->decimal('min_price', 10, 2);
            $table->decimal('max_price', 10, 2);
            $table->string('estimated_duration', 50); // e.g. "45-60 mins"
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // CHECK constraints (PostgreSQL). SQLite cannot add them after CREATE TABLE.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE services ADD CONSTRAINT services_price_range_check CHECK (min_price >= 0 AND min_price <= max_price)');
            DB::statement('ALTER TABLE services ADD CONSTRAINT services_base_price_check CHECK (base_price >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
