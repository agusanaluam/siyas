<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('instagram_settings', function (Blueprint $table) {
            $table->id(); $table->string('instagram_user_id')->nullable();
            $table->text('access_token')->nullable(); $table->string('username')->nullable();
            $table->boolean('enabled')->default(false); $table->unsignedSmallInteger('max_posts')->default(6);
            $table->string('api_version')->default('v21.0'); $table->timestamp('last_synced_at')->nullable(); $table->timestamps();
        });
        Schema::create('instagram_posts', function (Blueprint $table) {
            $table->id(); $table->string('instagram_id')->unique(); $table->text('caption')->nullable();
            $table->string('media_type', 32); $table->text('media_url'); $table->text('thumbnail_url')->nullable();
            $table->text('permalink'); $table->timestamp('posted_at'); $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('instagram_posts'); Schema::dropIfExists('instagram_settings'); }
};
