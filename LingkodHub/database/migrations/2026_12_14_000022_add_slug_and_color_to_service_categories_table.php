<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * slug: stable id used in frontend URLs (e.g. ?category=plumbing).
     * color: accent colour shown on the category card.
     */
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('slug', 100)->nullable()->unique()->after('id');
            $table->string('color', 7)->nullable()->after('icon'); // hex, e.g. #2563eb
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'color']);
        });
    }
};
