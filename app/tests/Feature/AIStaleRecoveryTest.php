<?php

namespace Tests\Feature;

use App\Models\AIGenerationJob;
use App\Models\AIGenerationLog;
use App\Models\Brand;
use App\Models\Content;
use App\Services\AI\AIGenerationJobService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AIStaleRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $database = DB::connection()->getDatabaseName();

        if ($database !== 'mitsuri_test') {
            throw new \RuntimeException(
                "ABORT: PHPUnit connected to {$database}, not mitsuri_test."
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

    private function createAttempt(): array
    {
        $brand = Brand::query()->create([
            'name' => 'Stale Recovery Test',
            'slug' => 'stale-recovery-' . Str::uuid(),
            'is_active' => true,
        ]);

        $content = Content::query()->create([
            'brand_id' => $brand->id,
            'title' => 'Stale Recovery Content',
            'slug' => 'stale-content-' . Str::uuid(),
            'content_type' => 'education',
            'format' => 'image',
            'brief' => 'Testing stale recovery.',
            'status' => 'draft',
            'target_platforms' => ['instagram'],
        ]);

        $service = app(AIGenerationJobService::class);
        $job = $service->createJob($content->id);
        $claimed = $service->claimJob($job->id);

        $this->assertNotNull($claimed);

        $token = $claimed->claim_token;
        $log = $service->beginAttempt($job->id, $token);

        return [
            'job' => $job->fresh(),
            'log' => $log->fresh(),
            'token' => $token,
        ];
    }

    private function runRecovery(): int
    {
        return Artisan::call('ai:recover-stale-logs', [
            '--minutes' => 15,
        ]);
    }

    public function test_stale_job_and_log_are_failed_atomically(): void
    {
        $fixture = $this->createAttempt();

        DB::table('ai_generation_logs')
            ->where('id', $fixture['log']->id)
            ->update([
                'started_at' => now()->subMinutes(20),
            ]);

        DB::table('ai_generation_jobs')
            ->where('id', $fixture['job']->id)
            ->update([
                'claim_expires_at' => now()->subMinutes(18),
            ]);

        $exitCode = $this->runRecovery();

        $this->assertSame(0, $exitCode);

        $job = $fixture['job']->fresh();
        $log = $fixture['log']->fresh();

        $this->assertSame(AIGenerationJob::STATUS_FAILED, $job->status);
        $this->assertSame(AIGenerationLog::STATUS_FAILED, $log->status);
        $this->assertSame('stale_processing', $job->last_error_type);
        $this->assertSame('stale_processing', $log->error_type);
        $this->assertNull($job->claim_token);
        $this->assertNull($job->claim_expires_at);
        $this->assertNotNull($job->completed_at);
        $this->assertNotNull($log->completed_at);
    }

    public function test_active_claim_is_not_recovered_even_when_log_is_old(): void
    {
        $fixture = $this->createAttempt();

        DB::table('ai_generation_logs')
            ->where('id', $fixture['log']->id)
            ->update([
                'started_at' => now()->subMinutes(20),
            ]);

        DB::table('ai_generation_jobs')
            ->where('id', $fixture['job']->id)
            ->update([
                'claim_expires_at' => now()->addMinutes(2),
            ]);

        $exitCode = $this->runRecovery();

        $this->assertSame(0, $exitCode);
        $this->assertSame(
            AIGenerationJob::STATUS_PROCESSING,
            $fixture['job']->fresh()->status
        );
        $this->assertSame(
            AIGenerationLog::STATUS_PROCESSING,
            $fixture['log']->fresh()->status
        );
    }

    public function test_mismatched_provider_log_is_skipped(): void
    {
        $fixture = $this->createAttempt();

        DB::table('ai_generation_logs')
            ->where('id', $fixture['log']->id)
            ->update([
                'started_at' => now()->subMinutes(20),
                'provider' => 'unexpected-provider',
            ]);

        DB::table('ai_generation_jobs')
            ->where('id', $fixture['job']->id)
            ->update([
                'claim_expires_at' => now()->subMinutes(18),
            ]);

        $exitCode = $this->runRecovery();

        $this->assertSame(0, $exitCode);
        $this->assertSame(
            AIGenerationJob::STATUS_PROCESSING,
            $fixture['job']->fresh()->status
        );
        $this->assertSame(
            AIGenerationLog::STATUS_PROCESSING,
            $fixture['log']->fresh()->status
        );
    }

    public function test_legacy_standalone_stale_log_is_recovered(): void
    {
        $log = AIGenerationLog::query()->create([
            'request_id' => (string) Str::uuid(),
            'status' => AIGenerationLog::STATUS_PROCESSING,
            'started_at' => now()->subMinutes(20),
            'provider' => 'google',
            'model' => 'test-model',
            'workflow_version' => 'v3',
        ]);

        $exitCode = $this->runRecovery();

        $this->assertSame(0, $exitCode);
        $this->assertSame(
            AIGenerationLog::STATUS_FAILED,
            $log->fresh()->status
        );
        $this->assertSame(
            'stale_processing',
            $log->fresh()->error_type
        );
        $this->assertNotNull($log->fresh()->completed_at);
    }
}
