<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic checks of uploaded government IDs (App\Services\IdChecks): results for the admin, never a decision.
 * The fingerprints let a new ID be compared with every other application's ID pictures.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('government_ids', function (Blueprint $table) {
            $table->char('front_sha256', 64)->nullable()->index();    // the exact file
            $table->char('back_sha256', 64)->nullable()->index();
            $table->char('front_dhash', 16)->nullable();              // the picture, so a resized or re-saved copy still matches
            $table->char('back_dhash', 16)->nullable();
            $table->string('check_risk', 10)->nullable();             // clear | review | high
            $table->json('check_result')->nullable();                 // findings, the AI's answer, what was skipped
            $table->timestamp('checked_at')->nullable()->index();
        });

        Schema::table('provider_profiles', function (Blueprint $table) {
            // When the applicant agreed that their ID may be checked, including by an AI service. Earlier applicants
            // never agreed, so their IDs only get the checks done on LingkodHub's own server.
            $table->timestamp('id_check_consent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('government_ids', function (Blueprint $table) {
            $table->dropIndex(['front_sha256']);
            $table->dropIndex(['back_sha256']);
            $table->dropIndex(['checked_at']);
            $table->dropColumn(['front_sha256', 'back_sha256', 'front_dhash', 'back_dhash', 'check_risk', 'check_result', 'checked_at']);
        });
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->dropColumn('id_check_consent_at'));
    }
};
