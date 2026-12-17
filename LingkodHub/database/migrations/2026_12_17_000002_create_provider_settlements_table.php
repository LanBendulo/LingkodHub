<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Money moved between LingkodHub and a provider outside of a booking:
 * a payout (LingkodHub sends the provider their e-wallet earnings) or
 * a remittance (the provider pays LingkodHub the fees on cash jobs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->index()->constrained('provider_profiles')->restrictOnDelete();
            $table->enum('direction', ['payout', 'remittance']);
            $table->decimal('amount', 10, 2);
            $table->enum('method', ['cash', 'gcash', 'maya', 'bank']);
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_settlements ADD CONSTRAINT provider_settlements_amount_check CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_settlements');
    }
};
