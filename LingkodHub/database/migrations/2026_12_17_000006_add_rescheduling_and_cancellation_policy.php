<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rescheduling and the cancellation policy:
 * - booking_reschedules: a new date/time asked for by the resident or the provider after the
 *   provider accepted (the other side accepts or declines), or changed directly by the resident
 *   while the request was still pending ('changed');
 * - bookings.cancelled_by / late_cancellation: who cancelled, and whether it was inside the
 *   24 hours before an accepted job (recorded, shown to admins and to providers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_reschedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('requested_by_role', ['resident', 'provider']);
            $table->date('previous_date');
            $table->time('previous_time');
            $table->date('proposed_date');
            $table->time('proposed_time');
            $table->text('reason')->nullable();
            $table->enum('status', ['pending', 'accepted', 'declined', 'withdrawn', 'expired', 'changed'])->default('pending');
            $table->text('response_note')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
        });

        // At most one open request per booking.
        DB::statement("CREATE UNIQUE INDEX booking_reschedules_one_pending ON booking_reschedules (booking_id) WHERE status = 'pending'");

        Schema::table('bookings', function (Blueprint $table) {
            $table->enum('cancelled_by', ['resident', 'provider', 'admin'])->nullable();
            $table->boolean('late_cancellation')->default(false);
            $table->index(['late_cancellation', 'cancelled_by']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['late_cancellation', 'cancelled_by']);
            $table->dropColumn(['cancelled_by', 'late_cancellation']);
        });
        Schema::dropIfExists('booking_reschedules');
    }
};
