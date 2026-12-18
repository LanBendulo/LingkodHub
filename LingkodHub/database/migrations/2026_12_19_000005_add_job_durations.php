<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How long a job keeps a provider busy, so bookings can't overlap (before, only the exact same
 * start time clashed).
 *
 * - services.duration_minutes: the longer end of estimated_duration ("1–2 hours" = 120), per unit for
 *   services priced per unit.
 * - bookings.duration_minutes: snapshot at booking time (duration x quantity), so later catalog
 *   changes don't move jobs already booked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedInteger('duration_minutes')->default(60)->after('estimated_duration');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedInteger('duration_minutes')->default(60)->after('booking_time');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE services ADD CONSTRAINT services_duration_check CHECK (duration_minutes > 0)');
            DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_duration_check CHECK (duration_minutes > 0)');
        }

        $catalog = json_decode(file_get_contents(database_path('seeders/data/service_catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($catalog as $category) {
            foreach ($category['services'] as $service) {
                DB::table('services')->where('name', $service['name'])->update(['duration_minutes' => $service['duration_minutes']]);
            }
        }

        // Bookings made before: the service's duration, times the quantity for per-unit services.
        DB::table('bookings')->orderBy('id')->select('id', 'provider_service_id', 'quantity', 'price_unit')
            ->chunkById(500, function ($bookings) {
                foreach ($bookings as $booking) {
                    $minutes = DB::table('provider_services')
                        ->join('services', 'services.id', '=', 'provider_services.service_id')
                        ->where('provider_services.id', $booking->provider_service_id)
                        ->value('services.duration_minutes') ?? 60;
                    $units = $booking->price_unit ? max(1, (int) $booking->quantity) : 1;
                    DB::table('bookings')->where('id', $booking->id)->update(['duration_minutes' => $minutes * $units]);
                }
            });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE services DROP CONSTRAINT IF EXISTS services_duration_check');
            DB::statement('ALTER TABLE bookings DROP CONSTRAINT IF EXISTS bookings_duration_check');
        }
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('duration_minutes'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('duration_minutes'));
    }
};
