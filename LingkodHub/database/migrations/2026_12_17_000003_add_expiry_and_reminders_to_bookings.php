<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The scheduled booking job (bookings:sweep):
 * - two new statuses: 'expired' (the provider never answered before the appointment time)
 *   and 'no-show' (an accepted job was never started);
 * - history rows written by LingkodHub itself have no user (changed_by is null);
 * - timestamps so each reminder is sent only once.
 */
return new class extends Migration
{
    private const OLD = ['pending', 'confirmed', 'scheduled', 'in-progress', 'completed', 'cancelled', 'declined'];

    private const NEW = [...self::OLD, 'expired', 'no-show'];

    public function up(): void
    {
        $this->setStatuses(self::NEW);

        Schema::table('booking_status_history', function (Blueprint $table) {
            $table->foreignId('changed_by')->nullable()->change();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('response_reminder_sent_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['response_reminder_sent_at', 'reminder_sent_at', 'overdue_notified_at']);
        });

        // Put the old statuses back (and give system-made history rows nobody to blame) before the constraints return.
        DB::table('bookings')->whereIn('status', ['expired', 'no-show'])->update(['status' => 'cancelled']);
        DB::table('booking_status_history')->whereIn('status', ['expired', 'no-show'])->update(['status' => 'cancelled']);
        DB::table('booking_status_history')->whereNull('changed_by')->delete();

        Schema::table('booking_status_history', function (Blueprint $table) {
            $table->foreignId('changed_by')->nullable(false)->change();
        });
        $this->setStatuses(self::OLD);
    }

    private function setStatuses(array $statuses): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $list = implode(', ', array_map(fn ($s) => "'{$s}'", $statuses));
            foreach (['bookings', 'booking_status_history'] as $table) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_status_check");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_status_check CHECK (status IN ({$list}))");
            }

            return;
        }

        // SQLite (tests): Laravel rebuilds the table with the new CHECK.
        Schema::table('bookings', fn (Blueprint $table) => $table->enum('status', $statuses)->default('pending')->change());
        Schema::table('booking_status_history', fn (Blueprint $table) => $table->enum('status', $statuses)->change());
    }
};
