<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();

            // Brand identity
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 20)->nullable();
            $table->string('secondary_color', 20)->nullable();
            $table->string('accent_color', 20)->nullable();

            // Contact information
            $table->string('website')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->text('address')->nullable();

            // Social media identity
            $table->string('instagram_username')->nullable();
            $table->string('threads_username')->nullable();

            // AI content guidelines
            $table->text('brand_voice')->nullable();
            $table->text('target_audience')->nullable();
            $table->text('content_guidelines')->nullable();

            $table->string('timezone')
                ->default('Asia/Jakarta');

            $table->string('language', 10)
                ->default('id');

            $table->jsonb('settings')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brands');
    }
};
