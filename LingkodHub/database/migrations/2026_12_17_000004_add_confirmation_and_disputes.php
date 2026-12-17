<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Residents confirm a job is done (or report a problem that an admin resolves):
 * - 'for-confirmation': the provider marked the job done and the resident has not answered yet;
 * - 'disputed': the resident reported a problem; an admin decides between completed and cancelled.
 */
return new class extends Migration
{
    private const OLD = ['pending', 'confirmed', 'scheduled', 'in-progress', 'completed', 'cancelled', 'declined', 'expired', 'no-show'];

    private const NEW = [...self::OLD, 'for-confirmation', 'disputed'];

    public function up(): void
    {
        $this->setStatuses(self::NEW);

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('marked_done_at')->nullable();
        });

        Schema::create('booking_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete(); // one report per booking
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('reason', ['not-done', 'unfinished', 'poor-quality', 'damage', 'overcharged', 'other']);
            $table->text('details');
            $table->enum('status', ['open', 'resolved'])->default('open');
            $table->enum('resolution', ['completed', 'cancelled'])->nullable();
            $table->text('resolution_notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_disputes');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('marked_done_at');
        });

        DB::table('bookings')->whereIn('status', ['for-confirmation', 'disputed'])->update(['status' => 'in-progress']);
        DB::table('booking_status_history')->whereIn('status', ['for-confirmation', 'disputed'])->delete();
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

        Schema::table('bookings', fn (Blueprint $table) => $table->enum('status', $statuses)->default('pending')->change());
        Schema::table('booking_status_history', fn (Blueprint $table) => $table->enum('status', $statuses)->change());
    }
};
