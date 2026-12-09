<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_plans', function (Blueprint $table) {
            $table->id();

            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();

            $table->string('name');
            $table->string('slug');

            $table->text('description')->nullable();
            $table->text('objective')->nullable();

            $table->date('start_date');
            $table->date('end_date');

            $table->jsonb('platforms')->nullable();
            $table->jsonb('content_mix')->nullable();
            $table->jsonb('posting_frequency')->nullable();

            $table->text('target_audience')->nullable();
            $table->text('ai_instructions')->nullable();

            $table->string('language', 10)->default('id');
            $table->string('timezone', 100)->default('Asia/Jakarta');

            $table->string('status', 30)->default('draft');

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['brand_id', 'slug']);
            $table->index(['brand_id', 'status']);
            $table->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_plans');
    }
};
