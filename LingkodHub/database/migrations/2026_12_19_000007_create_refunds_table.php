<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Partial refunds: part of the money a resident paid goes back while the job still counts as done.
 * Either an admin settled a reported problem by taking an amount off the price ('dispute'), or the price went down
 * after the resident had paid ('price-change'). The provider's share pays for it; LingkodHub keeps its fee.
 * (A cancelled booking's whole payment is still refunded on the payment itself.)
 *
 * booking_disputes.price_reduction: what the admin took off the service price when settling a report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('source', 20);
            $table->string('reason', 1000);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_reference', 100)->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['refunded_at', 'created_at']);
        });

        Schema::table('booking_disputes', function (Blueprint $table) {
            $table->decimal('price_reduction', 10, 2)->nullable()->after('resolution_notes');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_check CHECK (amount > 0)');
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_source_check CHECK (source IN ('dispute', 'price-change'))");
            DB::statement('ALTER TABLE booking_disputes ADD CONSTRAINT booking_disputes_price_reduction_check CHECK (price_reduction IS NULL OR price_reduction > 0)');
        }
    }

    public function down(): void
    {
        Schema::table('booking_disputes', function (Blueprint $table) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE booking_disputes DROP CONSTRAINT IF EXISTS booking_disputes_price_reduction_check');
            }
            $table->dropColumn('price_reduction');
        });
        Schema::dropIfExists('refunds');
    }
};
