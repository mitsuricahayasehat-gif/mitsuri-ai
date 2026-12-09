<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'ai_generation_jobs',
            function (Blueprint $table) {
                $table->id();

                $table->uuid('job_uuid')->unique();

                $table->foreignId('content_id')
                    ->constrained('contents')
                    ->restrictOnDelete();

                $table->foreignId('brand_id')
                    ->constrained('brands')
                    ->restrictOnDelete();

                $table->foreignId('user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                $table->foreignId('content_version_id')
                    ->nullable()
                    ->unique()
                    ->constrained('content_versions')
                    ->restrictOnDelete();

                $table->string('provider', 50);

                $table->string('model', 150);

                $table->string('workflow_version', 20);

                $table->string('status', 30)
                    ->default('queued');

                $table->smallInteger('attempts')
                    ->default(0);

                $table->smallInteger('max_attempts')
                    ->default(2);

                $table->smallInteger('last_http_status')
                    ->nullable();

                $table->string('last_error_type', 100)
                    ->nullable();

                $table->text('last_error_message')
                    ->nullable();

                $table->timestampTz('next_retry_at')
                    ->nullable();

                $table->timestampTz('queued_at');

                $table->timestampTz('started_at')
                    ->nullable();

                $table->timestampTz('completed_at')
                    ->nullable();

                $table->timestampTz('deadline_at');

                $table->uuid('claim_token')
                    ->nullable();

                $table->timestampTz('claim_expires_at')
                    ->nullable();

                $table->jsonb('metadata')
                    ->nullable();

                $table->timestampsTz();

                $table->index(
                    ['status', 'next_retry_at'],
                    'ai_jobs_status_retry_index'
                );

                $table->index(
                    ['status', 'claim_expires_at'],
                    'ai_jobs_status_claim_index'
                );

                $table->index(
                    ['status', 'deadline_at'],
                    'ai_jobs_status_deadline_index'
                );

                $table->index(
                    ['content_id', 'created_at'],
                    'ai_jobs_content_created_index'
                );

                $table->index(
                    ['brand_id', 'created_at'],
                    'ai_jobs_brand_created_index'
                );

                $table->index(
                    ['provider', 'model', 'status'],
                    'ai_jobs_provider_model_status_index'
                );

                $table->index('user_id');
            }
        );

        DB::statement("
            ALTER TABLE ai_generation_jobs
            ADD CONSTRAINT ai_jobs_status_check
            CHECK (
                status IN (
                    'queued',
                    'processing',
                    'retry_wait',
                    'cooldown_wait',
                    'success',
                    'failed',
                    'cancelled'
                )
            )
        ");

        DB::statement("
            ALTER TABLE ai_generation_jobs
            ADD CONSTRAINT ai_jobs_attempts_check
            CHECK (
                attempts >= 0
                AND max_attempts BETWEEN 1 AND 2
                AND attempts <= max_attempts
            )
        ");

        DB::statement("
            ALTER TABLE ai_generation_jobs
            ADD CONSTRAINT ai_jobs_http_status_check
            CHECK (
                last_http_status IS NULL
                OR last_http_status BETWEEN 100 AND 599
            )
        ");

        DB::statement("
            ALTER TABLE ai_generation_jobs
            ADD CONSTRAINT ai_jobs_deadline_check
            CHECK (deadline_at > queued_at)
        ");

        DB::statement("
            ALTER TABLE ai_generation_jobs
            ADD CONSTRAINT ai_jobs_claim_pair_check
            CHECK (
                (claim_token IS NULL)
                =
                (claim_expires_at IS NULL)
            )
        ");

        DB::statement("
            ALTER TABLE ai_generation_jobs
            ADD CONSTRAINT ai_jobs_success_version_check
            CHECK (
                (status = 'success')
                =
                (content_version_id IS NOT NULL)
            )
        ");

        DB::statement("
            CREATE UNIQUE INDEX ai_jobs_one_active_per_content
            ON ai_generation_jobs (content_id)
            WHERE status IN (
                'queued',
                'processing',
                'retry_wait',
                'cooldown_wait'
            )
        ");

        Schema::table(
            'ai_generation_logs',
            function (Blueprint $table) {
                $table->foreignId('generation_job_id')
                    ->nullable()
                    ->constrained('ai_generation_jobs')
                    ->restrictOnDelete();

                $table->smallInteger('attempt_number')
                    ->nullable();

                $table->unique(
                    ['generation_job_id', 'attempt_number'],
                    'ai_logs_job_attempt_unique'
                );
            }
        );

        DB::statement("
            ALTER TABLE ai_generation_logs
            ADD CONSTRAINT ai_logs_job_attempt_check
            CHECK (
                (
                    generation_job_id IS NULL
                    AND attempt_number IS NULL
                )
                OR
                (
                    generation_job_id IS NOT NULL
                    AND attempt_number IS NOT NULL
                    AND attempt_number BETWEEN 1 AND 2
                )
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE ai_generation_logs
            DROP CONSTRAINT ai_logs_job_attempt_check
        ");

        Schema::table(
            'ai_generation_logs',
            function (Blueprint $table) {
                $table->dropUnique(
                    'ai_logs_job_attempt_unique'
                );

                $table->dropForeign(
                    ['generation_job_id']
                );

                $table->dropColumn([
                    'generation_job_id',
                    'attempt_number',
                ]);
            }
        );

        Schema::dropIfExists('ai_generation_jobs');
    }
};
