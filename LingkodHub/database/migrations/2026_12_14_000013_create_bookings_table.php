<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resident_id')->index()->constrained('resident_profiles')->restrictOnDelete();
            $table->foreignId('provider_service_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('barangay_id')->index()->constrained()->restrictOnDelete();
            $table->date('booking_date');
            $table->time('booking_time');
            $table->text('address');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('platform_fee', 10, 2)->default(0);
            // Snapshot of the price at booking time, so later price changes don't alter old bookings.
            $table->decimal('total_amount', 10, 2);
            $table->text('notes')->nullable();
            $table->enum('status', ['pending', 'confirmed', 'scheduled', 'in-progress', 'completed', 'cancelled', 'declined'])
                ->default('pending');
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'booking_date']);
        });

        // CHECK constraints (PostgreSQL). SQLite cannot add them after CREATE TABLE.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_amounts_check CHECK (platform_fee >= 0 AND total_amount >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
