<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Price changes agreed on site: the provider proposes a new service price while working and the resident
 * approves or declines it. If the resident has already sent a GCash/Maya payment, the difference is a
 * second payment row (kind 'extra') that goes through the same admin check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->enum('kind', ['booking', 'extra'])->default('booking');
            $table->index(['booking_id', 'kind']);
        });

        Schema::create('price_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('previous_price', 10, 2);
            $table->decimal('proposed_price', 10, 2);
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'declined', 'withdrawn'])->default('pending');
            $table->text('response_note')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        // Only one proposal can wait for an answer at a time (PostgreSQL and SQLite both support partial indexes).
        DB::statement("CREATE UNIQUE INDEX price_adjustments_one_pending ON price_adjustments (booking_id) WHERE status = 'pending'");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE price_adjustments ADD CONSTRAINT price_adjustments_prices_check CHECK (previous_price >= 0 AND proposed_price > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('price_adjustments');

        DB::table('payments')->where('kind', 'extra')->delete();
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['booking_id', 'kind']);
            $table->dropColumn('kind');
        });
    }
};
