<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->index()->constrained()->cascadeOnDelete();
            $table->enum('status', ['pending', 'confirmed', 'scheduled', 'in-progress', 'completed', 'cancelled', 'declined']);
            $table->text('remarks')->nullable();
            $table->foreignId('changed_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_status_history');
    }
};
