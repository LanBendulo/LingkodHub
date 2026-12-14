<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_service_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->foreignId('barangay_id')->index()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            // Also serves as the index for provider_id (leading column).
            $table->unique(['provider_id', 'barangay_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_service_areas');
    }
};
