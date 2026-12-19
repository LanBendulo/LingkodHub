<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Real job times.
 *
 * - bookings.started_at: when the provider tapped Start. Before this, only the status history had it.
 * - bookings.actual_minutes: how long the job took, from Start to Mark as done.
 * - provider_services.duration_minutes: the provider's own usual time for the service (per unit for per-unit
 *   services), between half and double the catalogue time; null uses the catalogue time. New bookings block
 *   this long.
 *
 * Jobs started before this get their start time from the status history, so past jobs count too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable()->after('duration_minutes');
            $table->unsignedInteger('actual_minutes')->nullable()->after('started_at');
        });
        Schema::table('provider_services', function (Blueprint $table) {
            $table->unsignedInteger('duration_minutes')->nullable()->after('price');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_services ADD CONSTRAINT provider_services_duration_check CHECK (duration_minutes IS NULL OR duration_minutes > 0)');
        }

        DB::table('bookings')->whereIn('status', ['in-progress', 'for-confirmation', 'disputed', 'completed'])
            ->orderBy('id')->select('id', 'marked_done_at')
            ->chunkById(500, function ($bookings) {
                foreach ($bookings as $booking) {
                    $started = DB::table('booking_status_history')->where('booking_id', $booking->id)
                        ->where('status', 'in-progress')->orderBy('id')->value('created_at');
                    if (! $started) {
                        continue;
                    }
                    $minutes = $booking->marked_done_at
                        ? max(0, (int) Carbon::parse($started)->diffInMinutes(Carbon::parse($booking->marked_done_at)))
                        : null;
                    DB::table('bookings')->where('id', $booking->id)->update(['started_at' => $started, 'actual_minutes' => $minutes]);
                }
            });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_services DROP CONSTRAINT IF EXISTS provider_services_duration_check');
        }
        Schema::table('provider_services', fn (Blueprint $table) => $table->dropColumn('duration_minutes'));
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['started_at', 'actual_minutes']));
    }
};
