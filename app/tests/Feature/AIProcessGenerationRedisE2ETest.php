<?php

namespace Tests\Feature;

use App\Jobs\ProcessAIGenerationJob;
use App\Models\AIGenerationJob;
use App\Models\Brand;
use App\Models\Content;
use App\Models\ContentVersion;
use App\Services\AI\AIGenerationJobService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class AIProcessGenerationRedisE2ETest extends TestCase
{
    private ?int $brandId = null;
    private ?int $contentId = null;
    private ?int $jobId = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDatabaseName() !== 'mitsuri_test') {
            throw new RuntimeException(
                'E2E test hanya boleh berjalan pada database mitsuri_test.'
            );
        }

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if (DB::connection()->getDatabaseName() === 'mitsuri_test') {
            if ($this->jobId) {
                DB::table('ai_generation_logs')
                    ->where('generation_job_id', $this->jobId)
                    ->delete();

                DB::table('ai_generation_jobs')
                    ->where('id', $this->jobId)
                    ->delete();
            }

            if ($this->contentId) {
                DB::table('content_versions')
                    ->where('content_id', $this->contentId)
                    ->delete();

                DB::table('contents')
                    ->where('id', $this->contentId)
                    ->delete();
            }

            if ($this->brandId) {
                DB::table('brands')
                    ->where('id', $this->brandId)
                    ->delete();
            }
        }

        parent::tearDown();
    }

    public function test_generation_job_runs_through_real_redis_queue_and_saves_content_version(): void
    {
        $brand = Brand::query()->create([
            'name' => 'Redis E2E Test',
            'slug' => 'redis-e2e-' . Str::uuid(),
            'is_active' => true,
        ]);

        $this->brandId = $brand->id;

        $content = Content::query()->create([
            'brand_id' => $brand->id,
            'title' => 'Redis E2E Content Test',
            'slug' => 'redis-e2e-content-' . Str::uuid(),
            'content_type' => 'education',
            'format' => 'image',
            'brief' => 'Konten edukasi untuk pengujian Redis E2E.',
            'status' => 'draft',
            'target_platforms' => ['instagram_feed'],
        ]);

        $this->contentId = $content->id;

        $generationJob = app(AIGenerationJobService::class)
            ->createJob($content->id);

        $this->jobId = $generationJob->id;

        Http::fake(function ($request) {
            $requestId = $request['request_id'];

            return Http::response([
                'data' => [
                    'headline' => 'Mitsuri Wellness',
                    'caption' => 'Rawat tubuh dan nikmati relaksasi.',
                    'script' => null,
                    'visual_brief' => 'Visual suasana treatment yang nyaman.',
                    'call_to_action' => 'Booking sekarang.',
                    'hashtags' => ['#Mitsuri', '#Wellness'],
                    'platform_overrides' => [
                        'instagram_feed' => [
                            'headline' => 'Mitsuri Wellness',
                            'caption' => 'Rawat tubuh dan nikmati relaksasi.',
                            'script' => null,
                            'visual_brief' => 'Visual suasana treatment yang nyaman.',
                            'call_to_action' => 'Booking sekarang.',
                            'hashtags' => ['#Mitsuri', '#Wellness'],
                        ],
                    ],
                    'language' => 'id',
                ],
                'metadata' => [
                    'schema_version' => '1.0',
                    'request_id' => $requestId,
                    'provider' => 'google',
                    'model' => 'gemini-3.5-flash-lite',
                    'model_source' => 'provider',
                    'workflow_version' => 'v3',
                    'finish_reason' => 'STOP',
                ],
            ], 200);
        });

        $queueName = 'ai-generation-e2e-' . Str::lower(Str::random(10));

        $queuedJob = (new ProcessAIGenerationJob($generationJob->id))
            ->onQueue($queueName);

        dispatch($queuedJob);

        $worker = app('queue.worker');

        $options = new WorkerOptions(
            'mitsuri-e2e',
            0,
            128,
            180,
            0,
            1,
            true,
            false,
            1,
            30
        );

        $worker->runNextJob('redis-ai', $queueName, $options);

        $freshJob = AIGenerationJob::query()->findOrFail(
            $generationJob->id
        );

        $this->assertSame(
            AIGenerationJob::STATUS_SUCCESS,
            $freshJob->status,
            'Generation job harus berakhir dengan status success.'
        );

        $this->assertNotNull(
            $freshJob->content_version_id,
            'Job harus memiliki content_version_id.'
        );

        $version = ContentVersion::query()->findOrFail(
            $freshJob->content_version_id
        );

        $this->assertSame($content->id, $version->content_id);
        $this->assertSame('ai', $version->source);
        $this->assertSame('Mitsuri Wellness', $version->headline);

        $this->assertTrue(
            $freshJob->generationLogs()->exists(),
            'Generation log harus tercatat.'
        );

        Http::assertSent(function ($request) {
            return str_contains(
                $request->url(),
                '/webhook/mitsuri-ai/generate-content-v3'
            );
        });
    }
}
