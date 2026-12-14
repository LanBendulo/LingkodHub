<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Business details collected by provider registration that the original ERD had no place for.
     * Nullable at the database level; registration validation requires the ones the form requires.
     */
    public function up(): void
    {
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->string('business_phone', 20)->nullable()->after('business_name');
            $table->foreignId('barangay_id')->nullable()->after('business_phone')
                ->index()->constrained()->restrictOnDelete();
            $table->text('address')->nullable()->after('barangay_id');
            $table->string('postal_code', 10)->nullable()->after('address');
            $table->text('introduction')->nullable()->after('bio'); // short intro shown on the profile
            $table->string('logo')->nullable()->after('introduction'); // path on the public disk
        });
    }

    public function down(): void
    {
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('barangay_id');
            $table->dropColumn(['business_phone', 'address', 'postal_code', 'introduction', 'logo']);
        });
    }
};
