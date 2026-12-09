<?php

namespace Tests\Feature;

use App\Exceptions\AI\AIRequestException;
use App\Jobs\ProcessAIGenerationJob;
use App\Models\AIGenerationJob;
use App\Models\AIGenerationLog;
use App\Models\Brand;
use App\Models\Content;
use App\Models\ContentVersion;
use App\Services\AI\AICooldownService;
use App\Services\AI\AIContentOutputValidator;
use App\Services\AI\AIGenerationJobService;
use App\Services\AI\N8nContentClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class AIProcessGenerationJobTest extends TestCase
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

    private function createQueuedJob(): AIGenerationJob
    {
        $brand = Brand::query()->create([
            'name' => 'Worker Test',
            'slug' => 'worker-test-' . Str::uuid(),
            'is_active' => true,
        ]);

        $content = Content::query()->create([
            'brand_id' => $brand->id,
            'title' => 'Worker Integration Test',
            'slug' => 'worker-test-content-' . Str::uuid(),
            'content_type' => 'education',
            'format' => 'image',
            'brief' => 'Testing AI worker integration.',
            'status' => 'draft',
            'target_platforms' => ['instagram_feed'],
        ]);

        return app(AIGenerationJobService::class)
            ->createJob($content->id);
    }

    private function validResponse(string $requestId): array
    {
        $platformContent = [
            'headline' => 'Mitsuri Wellness',
            'caption' => 'Rawat tubuh dan nikmati relaksasi.',
            'script' => null,
            'visual_brief' => 'Visual suasana treatment yang nyaman.',
            'call_to_action' => 'Booking sekarang.',
            'hashtags' => ['Mitsuri', 'Wellness'],
        ];

        return [
            'data' => [
                'headline' => 'Mitsuri Wellness',
                'caption' => 'Rawat tubuh dan nikmati relaksasi.',
                'script' => null,
                'visual_brief' => 'Visual suasana treatment yang nyaman.',
                'call_to_action' => 'Booking sekarang.',
                'hashtags' => ['Mitsuri', 'Wellness'],
                'platform_overrides' => [
                    'instagram_feed' => $platformContent,
                ],
                'language' => 'id',
            ],
            'metadata' => [
                'request_id' => $requestId,
                'provider' => N8nContentClient::PROVIDER,
                'model' => N8nContentClient::MODEL,
                'workflow_version' => N8nContentClient::WORKFLOW_VERSION,
                'model_source' => 'configured',
                'http_status' => 200,
            ],
        ];
    }

    private function runWorker(
        AIGenerationJob $job,
        $client,
        $cooldown
    ): void {
        app(ProcessAIGenerationJob::class, [
            'generationJobId' => $job->id,
        ])->handle(
            app(AIGenerationJobService::class),
            $cooldown,
            $client,
            app(AIContentOutputValidator::class)
        );
    }

    public function test_worker_success_creates_content_version(): void
    {
        $job = $this->createQueuedJob();

        $client = Mockery::mock(N8nContentClient::class);
        $client->shouldReceive('generateWithMetadata')
            ->once()
            ->andReturnUsing(
                fn ($content, $requestId) => $this->validResponse($requestId)
            );

        $cooldown = Mockery::mock(AICooldownService::class);
        $cooldown->shouldReceive('isCoolingDown')
            ->once()
            ->andReturnFalse();

        $this->runWorker($job, $client, $cooldown);

        $result = $job->fresh();

        $this->assertSame(AIGenerationJob::STATUS_SUCCESS, $result->status);
        $this->assertNotNull($result->content_version_id);

        $this->assertDatabaseHas('content_versions', [
            'id' => $result->content_version_id,
            'content_id' => $job->content_id,
            'source' => 'ai',
        ]);

        $this->assertDatabaseHas('ai_generation_logs', [
            'generation_job_id' => $job->id,
            'status' => 'success',
        ]);
    }

    public function test_worker_invalid_output_fails_without_creating_version(): void
    {
        $job = $this->createQueuedJob();

        $client = Mockery::mock(N8nContentClient::class);
        $client->shouldReceive('generateWithMetadata')
            ->once()
            ->andReturnUsing(function ($content, $requestId) {
                $response = $this->validResponse($requestId);
                unset($response['data']['headline']);

                return $response;
            });

        $cooldown = Mockery::mock(AICooldownService::class);
        $cooldown->shouldReceive('isCoolingDown')
            ->once()
            ->andReturnFalse();

        $this->runWorker($job, $client, $cooldown);

        $result = $job->fresh();

        $this->assertSame(AIGenerationJob::STATUS_FAILED, $result->status);
        $this->assertNull($result->content_version_id);

        $this->assertDatabaseHas('ai_generation_logs', [
            'generation_job_id' => $job->id,
            'status' => 'failed',
            'error_type' => 'validation_error',
        ]);

        $this->assertSame(
            0,
            ContentVersion::query()
                ->where('content_id', $job->content_id)
                ->count()
        );
    }

    public function test_worker_503_schedules_retry_and_activates_cooldown(): void
    {
        $job = $this->createQueuedJob();

        $client = Mockery::mock(N8nContentClient::class);
                $client->shouldReceive('generateWithMetadata')
            ->once()
            ->andReturnUsing(function ($content, $requestId) {
                throw new AIRequestException(
                    'service_unavailable',
                    503,
                    ['request_id' => $requestId],
                    null,
                    [
                        'schema_version' => '1.0',
                        'source' => 'provider_http_response',
                        'http_status' => 503,
                        'provider_error_code' => 503,
                        'provider_error_status' => 'UNAVAILABLE',
                        'rejection_confirmed' => true,
                        'temporary_rate_limit' => false,
                        'retry_after_seconds' => null,
                    ]
                );
            });
$cooldown = Mockery::mock(AICooldownService::class);
        $cooldown->shouldReceive('isCoolingDown')
            ->once()
            ->andReturnFalse();

        $cooldown->shouldReceive('activate')
            ->once()
            ->with(
                N8nContentClient::PROVIDER,
                N8nContentClient::MODEL,
                30
            );

        $this->runWorker($job, $client, $cooldown);

        $result = $job->fresh();

        $this->assertSame('retry_wait', $result->status);
        $this->assertNotNull($result->next_retry_at);
        $this->assertSame(
            30,
            $result->metadata['last_retry']['delay_seconds'] ?? null
        );

        $this->assertDatabaseHas('ai_generation_logs', [
            'generation_job_id' => $job->id,
            'status' => 'failed',
            'error_type' => 'service_unavailable',
        ]);

        $this->assertNull($result->content_version_id);
    }
}
