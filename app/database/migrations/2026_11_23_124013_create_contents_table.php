<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contents', function (Blueprint $table) {
            $table->id();

            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete();

            $table->foreignId('content_plan_id')
                ->nullable()
                ->constrained('content_plans')
                ->nullOnDelete();

            $table->foreignId('campaign_id')
                ->nullable()
                ->constrained('campaigns')
                ->nullOnDelete();

            $table->string('title');
            $table->string('slug');

            $table->string('content_type', 30)->default('education');
            $table->string('format', 30)->default('image');

            $table->text('brief')->nullable();
            $table->text('objective')->nullable();
            $table->text('target_audience')->nullable();

            $table->jsonb('target_platforms')->nullable();

            $table->date('planned_date')->nullable();

            $table->string('status', 30)->default('draft');

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['brand_id', 'slug']);
            $table->index(['brand_id', 'status']);
            $table->index(['content_plan_id', 'planned_date']);
            $table->index(['campaign_id', 'planned_date']);
            $table->index(['planned_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contents');
    }
};
