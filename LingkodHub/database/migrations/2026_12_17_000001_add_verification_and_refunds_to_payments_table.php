<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-wallet payments go to LingkodHub's own GCash/Maya account: the resident sends the money,
 * enters the reference number (submitted_at), and an admin checks it (verified_by).
 * Cash is confirmed by the provider. Refunds are recorded by an admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('reference_number');
            $table->foreignId('confirmed_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
            $table->string('remarks', 500)->nullable()->after('confirmed_by');
            $table->timestamp('refunded_at')->nullable()->after('remarks');
            $table->string('refund_reference', 100)->nullable()->after('refunded_at');
            $table->foreignId('refunded_by')->nullable()->after('refund_reference')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn(['submitted_at', 'remarks', 'refunded_at', 'refund_reference']);
        });
    }
};
