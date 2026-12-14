<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_name', 150);
            $table->text('bio')->nullable();
            $table->smallInteger('experience_years')->default(0);
            // Cached from reviews; update whenever a review is created, edited or deleted.
            $table->decimal('average_rating', 3, 2)->default(0);
            $table->integer('total_reviews')->default(0);
            $table->boolean('is_verified')->default(false);
            $table->enum('verification_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();
        });

        // CHECK constraints (PostgreSQL). SQLite cannot add them after CREATE TABLE.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_profiles ADD CONSTRAINT provider_profiles_average_rating_check CHECK (average_rating BETWEEN 0 AND 5)');
            DB::statement('ALTER TABLE provider_profiles ADD CONSTRAINT provider_profiles_experience_years_check CHECK (experience_years >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_profiles');
    }
};
