<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_generation_logs', function (Blueprint $table) {

            $table->id();

            // Unique request identifier.
            $table->uuid('request_id')->unique();

            // Relationships.
            $table->foreignId('brand_id')
                ->nullable()
                ->constrained('brands')
                ->nullOnDelete();

            $table->foreignId('content_id')
                ->nullable()
                ->constrained('contents')
                ->nullOnDelete();

            $table->foreignId('content_version_id')
                ->nullable()
                ->constrained('content_versions')
                ->nullOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // AI provider information.
            $table->string('provider', 50)->nullable();

            $table->string('model', 150)->nullable();

            $table->string('model_source', 30)->nullable();

            $table->string('prompt_version', 20)->nullable();

            $table->string('workflow_version', 20)->nullable();

            // Request lifecycle.
            $table->string('status', 30)
                ->default('processing');

            $table->unsignedSmallInteger('http_status')
                ->nullable();

            $table->unsignedBigInteger('duration_ms')
                ->nullable();

            // Token usage.
            $table->unsignedBigInteger('input_tokens')
                ->nullable();

            $table->unsignedBigInteger('output_tokens')
                ->nullable();

            $table->unsignedBigInteger('total_tokens')
                ->nullable();

            // Cost tracking.
            $table->decimal('estimated_cost', 18, 6)
                ->nullable();

            $table->string('currency', 3)
                ->default('IDR');

            // Failure information.
            $table->string('error_type', 100)
                ->nullable();

            $table->text('error_message')
                ->nullable();

            // Additional request metadata.
            $table->jsonb('metadata')->nullable();

            // Request timestamps.
            $table->timestampTz('started_at');

            $table->timestampTz('completed_at')
                ->nullable();

            $table->timestampsTz();

            // Monitoring and reporting indexes.
            $table->index(['status', 'started_at']);

            $table->index(['provider', 'started_at']);

            $table->index(['brand_id', 'started_at']);

            $table->index(['content_id', 'started_at']);

            $table->index('content_version_id');

            $table->index('user_id');

            $table->index('started_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generation_logs');
    }
};
