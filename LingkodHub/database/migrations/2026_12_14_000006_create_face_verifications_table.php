<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('face_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->index()->constrained('provider_profiles')->cascadeOnDelete();
            $table->string('selfie_image');
            $table->text('admin_review_notes')->nullable();
            $table->enum('verification_result', ['pending', 'passed', 'failed'])->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('face_verifications');
    }
};
