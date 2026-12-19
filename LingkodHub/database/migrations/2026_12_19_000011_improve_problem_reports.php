<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Better problem reports:
 * - photos with a report ('problem') and with the provider's answer ('answer') in booking_images;
 * - the provider's one written answer on booking_disputes;
 * - reports up to a few days after a job was completed (after_completion), which needs bookings.completed_at;
 * - a new reason, "The problem came back".
 */
return new class extends Migration
{
    private const STAGES = ['before', 'during', 'after', 'problem', 'answer'];

    private const OLD_STAGES = ['before', 'during', 'after'];

    private const REASONS = ['not-done', 'unfinished', 'poor-quality', 'damage', 'overcharged', 'returned', 'other'];

    private const OLD_REASONS = ['not-done', 'unfinished', 'poor-quality', 'damage', 'overcharged', 'other'];

    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable();
        });
        // When each completed job became completed, from its history.
        DB::table('bookings')->where('status', 'completed')->orderBy('id')->each(function ($booking) {
            $at = DB::table('booking_status_history')->where('booking_id', $booking->id)->where('status', 'completed')->max('created_at');
            DB::table('bookings')->where('id', $booking->id)->update(['completed_at' => $at ?? $booking->updated_at]);
        });

        Schema::table('booking_disputes', function (Blueprint $table) {
            $table->boolean('after_completion')->default(false);
            $table->text('response')->nullable();
            $table->timestamp('responded_at')->nullable();
        });

        $this->allow(self::STAGES, self::REASONS);
    }

    public function down(): void
    {
        DB::table('booking_images')->whereIn('stage', ['problem', 'answer'])->delete();
        DB::table('booking_disputes')->where('reason', 'returned')->update(['reason' => 'other']);
        $this->allow(self::OLD_STAGES, self::OLD_REASONS);

        Schema::table('booking_disputes', function (Blueprint $table) {
            $table->dropColumn(['after_completion', 'response', 'responded_at']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }

    /** PostgreSQL keeps enum values in CHECK constraints; SQLite (tests) gets plain text columns. */
    private function allow(array $stages, array $reasons): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE booking_images DROP CONSTRAINT IF EXISTS booking_images_stage_check');
            DB::statement('ALTER TABLE booking_images ADD CONSTRAINT booking_images_stage_check CHECK (stage IN ('.$this->list($stages).'))');
            DB::statement('ALTER TABLE booking_disputes DROP CONSTRAINT IF EXISTS booking_disputes_reason_check');
            DB::statement('ALTER TABLE booking_disputes ADD CONSTRAINT booking_disputes_reason_check CHECK (reason IN ('.$this->list($reasons).'))');

            return;
        }

        Schema::table('booking_images', fn (Blueprint $table) => $table->string('stage', 20)->change());
        Schema::table('booking_disputes', fn (Blueprint $table) => $table->string('reason', 30)->change());
    }

    private function list(array $values): string
    {
        return implode(', ', array_map(fn ($v) => "'{$v}'", $values));
    }
};
