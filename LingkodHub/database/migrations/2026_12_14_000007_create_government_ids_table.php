<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('government_ids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->index()->constrained('provider_profiles')->cascadeOnDelete();
            $table->string('id_type', 50); // e.g. National ID, UMID, Passport, Driver's License
            $table->string('front_image');
            $table->string('back_image')->nullable();
            $table->enum('review_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('government_ids');
    }
};
