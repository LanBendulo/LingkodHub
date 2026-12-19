<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Requests providers send to LingkodHub: a new business name, or a service that isn't in the catalogue.
 * details holds what was asked for (JSON); reason is the provider's note; admin_note the admin's answer.
 *
 * Also: provider_profiles remember the previous name (shown as "formerly" for a while), and every booking
 * keeps the business name it was made under, so finished bookings and receipts don't change after a rename.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('pending');
            $table->json('details');
            $table->text('reason')->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'type']);
            $table->index(['provider_id', 'status']);
        });

        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->string('previous_business_name', 150)->nullable();
            $table->timestamp('business_name_changed_at')->nullable();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('provider_name', 150)->nullable();
        });

        DB::statement('UPDATE bookings SET provider_name = (SELECT pp.business_name FROM provider_services ps
            JOIN provider_profiles pp ON pp.id = ps.provider_id WHERE ps.id = bookings.provider_service_id)');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE provider_requests ADD CONSTRAINT provider_requests_type_check CHECK (type IN ('business_name', 'new_service'))");
            DB::statement("ALTER TABLE provider_requests ADD CONSTRAINT provider_requests_status_check CHECK (status IN ('pending', 'approved', 'declined', 'withdrawn'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_requests');
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->dropColumn(['previous_business_name', 'business_name_changed_at']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('provider_name');
        });
    }
};
