<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saves when a job marked done will be confirmed automatically. Admins can now change the auto-confirm rule, and a
 * change should not move the deadline residents were already told about.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('auto_confirm_at')->nullable()->after('marked_done_at')->index();
        });

        // Jobs marked done before this change keep the rule that applied then (48 hours).
        DB::table('bookings')->whereNotNull('marked_done_at')->orderBy('id')->select(['id', 'marked_done_at'])
            ->each(function ($row) {
                DB::table('bookings')->where('id', $row->id)->update([
                    'auto_confirm_at' => Carbon::parse($row->marked_done_at, 'UTC')->addHours(48),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['auto_confirm_at']);
            $table->dropColumn('auto_confirm_at');
        });
    }
};
