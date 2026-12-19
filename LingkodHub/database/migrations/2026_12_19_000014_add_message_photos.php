<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photos in booking chats: up to 3 per message, stored on the private disk (like work photos). A message can be
 * photos only, so its text becomes optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->index()->constrained()->cascadeOnDelete();
            $table->string('image_path');
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->text('body')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_images');
        Schema::table('messages', function (Blueprint $table) {
            $table->text('body')->nullable(false)->change();
        });
    }
};
