<?php

namespace Tests\Feature;

use App\Models\AIGenerationJob;
use App\Models\AIGenerationLog;
use App\Models\Brand;
use App\Models\Content;
use App\Services\AI\AIGenerationJobService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AIGenerationFinalizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $database = DB::connection()->getDatabaseName();

        if ($database !== 'mitsuri_test') {
            throw new \RuntimeException(
                "ABORT: PHPUnit terhubung ke {$database}, bukan mitsuri_test."
            );
        }

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    private function createProcessingAttempt(): array
    {
        $brand = Brand::query()->create([
            'name' => 'Finalization Test',
            'slug' => 'finalization-test-' . Str::uuid(),
            'is_active' => true,
        ]);

        $content = Content::query()->create([
            'brand_id' => $brand->id,
            'title' => 'AI Finalization Test',
            'slug' => 'ai-finalization-' . Str::uuid(),
            'content_type' => 'education',
            'format' => 'image',
            'brief' => 'Testing atomic AI finalization.',
            'status' => 'draft',
            'target_platforms' => ['instagram'],
        ]);

        $service = app(AIGenerationJobService::class);

        $job = $service->createJob($content->id);

        $claimed = $service->claimJob($job->id);

        $this->assertNotNull($claimed);
        $this->assertNotEmpty($claimed->claim_token);

        $claimToken = $claimed->claim_token;

        $log = $service->beginAttempt(
            $job->id,
            $claimToken
        );

        return [
            'service' => $service,
            'content' => $content,
            'job' => $job->fresh(),
            'claim_token' => $claimToken,
            'log' => $log,
        ];
    }

    private function successMetadata(
        AIGenerationJob $job,
        AIGenerationLog $log
    ): array {
        return [
            'request_id' => $log->request_id,
            'provider' => $job->provider,
            'model' => $job->model,
            'workflow_version' => $job->workflow_version,
            'model_source' => 'configured',
            'http_status' => 200,
        ];
    }

    public function test_finalize_success_creates_version_and_completes_job(): void
    {
        $fixture = $this->createProcessingAttempt();

        $result = $fixture['service']->finalizeSuccess(
            $fixture['job']->id,
            $fixture['claim_token'],
            $fixture['log']->id,
            [
                'headline' => 'Test AI Success',
                'caption' => 'Konten berhasil dibuat.',
                'language' => 'id',
            ],
            $this->successMetadata(
                $fixture['job'],
                $fixture['log']
            ),
            2500
        );

        $this->assertSame(
            AIGenerationJob::STATUS_SUCCESS,
            $result->status
        );

        $this->assertNotNull($result->content_version_id);
        $this->assertNotNull($result->completed_at);
        $this->assertNull($result->claim_token);

        $this->assertDatabaseHas('content_versions', [
            'id' => $result->content_version_id,
            'content_id' => $fixture['content']->id,
            'version_number' => 1,
            'source' => 'ai',
        ]);

        $this->assertDatabaseHas('ai_generation_logs', [
            'id' => $fixture['log']->id,
            'status' => 'success',
            'content_version_id' => $result->content_version_id,
        ]);
    }

    public function test_finalize_failure_completes_job_and_log_as_failed(): void
    {
        $fixture = $this->createProcessingAttempt();

        $result = $fixture['service']->finalizeFailure(
            $fixture['job']->id,
            $fixture['claim_token'],
            $fixture['log']->id,
            'unexpected_error',
            1500,
            500,
            [
                'request_id' => $fixture['log']->request_id,
                'http_status' => 500,
            ]
        );

        $this->assertSame(
            AIGenerationJob::STATUS_FAILED,
            $result->status
        );

        $this->assertNotNull($result->completed_at);
        $this->assertNull($result->claim_token);

        $this->assertDatabaseHas('ai_generation_logs', [
            'id' => $fixture['log']->id,
            'status' => 'failed',
            'error_type' => 'unexpected_error',
        ]);

        $this->assertDatabaseMissing('content_versions', [
            'content_id' => $fixture['content']->id,
        ]);
    }

    public function test_finalize_rejects_wrong_claim_token_without_partial_changes(): void
    {
        $fixture = $this->createProcessingAttempt();

        try {
            $fixture['service']->finalizeFailure(
                $fixture['job']->id,
                (string) Str::uuid(),
                $fixture['log']->id,
                'unexpected_error',
                1000
            );

            $this->fail('Wrong claim token should be rejected.');
        } catch (ValidationException) {
            // Expected.
        }

        $this->assertDatabaseHas('ai_generation_jobs', [
            'id' => $fixture['job']->id,
            'status' => 'processing',
        ]);

        $this->assertDatabaseHas('ai_generation_logs', [
            'id' => $fixture['log']->id,
            'status' => 'processing',
        ]);
    }

    public function test_finalize_rejects_mismatched_request_metadata(): void
    {
        $fixture = $this->createProcessingAttempt();

        $metadata = $this->successMetadata(
            $fixture['job'],
            $fixture['log']
        );

        $metadata['request_id'] = (string) Str::uuid();

        try {
            $fixture['service']->finalizeSuccess(
                $fixture['job']->id,
                $fixture['claim_token'],
                $fixture['log']->id,
                [
                    'headline' => 'Invalid Metadata',
                    'caption' => 'Test caption.',
                    'language' => 'id',
                ],
                $metadata,
                1000
            );

            $this->fail('Mismatched request metadata should be rejected.');
        } catch (ValidationException) {
            // Expected.
        }

        $this->assertDatabaseHas('ai_generation_jobs', [
            'id' => $fixture['job']->id,
            'status' => 'processing',
        ]);

        $this->assertDatabaseHas('ai_generation_logs', [
            'id' => $fixture['log']->id,
            'status' => 'processing',
        ]);

        $this->assertDatabaseMissing('content_versions', [
            'content_id' => $fixture['content']->id,
        ]);
    }

    public function test_finalize_success_rolls_back_if_version_validation_fails(): void
    {
        $fixture = $this->createProcessingAttempt();

        try {
            $fixture['service']->finalizeSuccess(
                $fixture['job']->id,
                $fixture['claim_token'],
                $fixture['log']->id,
                [
                    'headline' => 'Invalid Version',
                    'language' => 'id',
                ],
                $this->successMetadata(
                    $fixture['job'],
                    $fixture['log']
                ),
                1000
            );

            $this->fail('Invalid content version should be rejected.');
        } catch (ValidationException) {
            // Expected.
        }

        $this->assertDatabaseHas('ai_generation_jobs', [
            'id' => $fixture['job']->id,
            'status' => 'processing',
            'content_version_id' => null,
        ]);

        $this->assertDatabaseHas('ai_generation_logs', [
            'id' => $fixture['log']->id,
            'status' => 'processing',
            'content_version_id' => null,
        ]);

        $this->assertDatabaseMissing('content_versions', [
            'content_id' => $fixture['content']->id,
        ]);
    }
}
