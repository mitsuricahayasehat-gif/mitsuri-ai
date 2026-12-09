<?php

namespace App\Console\Commands;

use App\Models\AIGenerationJob;
use App\Models\AIGenerationLog;
use App\Models\Content;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecoverStaleAILogs extends Command
{
    protected $signature = 'ai:recover-stale-logs
        {--minutes=15 : Stale processing threshold}
        {--dry-run : Preview without updating records}';

    protected $description = 'Recover stale AI generation logs and jobs atomically';

    private const STALE_ERROR_TYPE = 'stale_processing';

    private const STALE_ERROR_MESSAGE =
        'AI generation did not complete within the allowed time.';

    public function handle(): int
    {
        $minutes = filter_var(
            $this->option('minutes'),
            FILTER_VALIDATE_INT
        );

        if ($minutes === false || $minutes < 15) {
            $this->error('Threshold must be at least 15 minutes.');
            return self::FAILURE;
        }

        $now = now();
        $cutoff = $now->copy()->subMinutes($minutes);

        $query = AIGenerationLog::query()
            ->where('status', AIGenerationLog::STATUS_PROCESSING)
            ->where('started_at', '<=', $cutoff);

        $count = (clone $query)->count();

        $this->info('=== AI STALE RECOVERY ===');
        $this->line('THRESHOLD: '.$minutes.' minutes');
        $this->line('STALE LOGS FOUND: '.$count);

        if ($this->option('dry-run')) {
            $this->info('MODE: DRY RUN');
            $this->line('UPDATED LOGS: 0');
            return self::SUCCESS;
        }

        $stats = [
            'recovered' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        $query->orderBy('id')->chunkById(
            100,
            function ($logs) use ($cutoff, &$stats): void {
                foreach ($logs as $candidate) {
                    try {
                        $result = $this->recoverOne(
                            (int) $candidate->id,
                            $cutoff
                        );

                        $stats[$result]++;
                    } catch (Throwable $e) {
                        $stats['errors']++;

                        $this->error(
                            'Recovery transaction failed for log ID '
                            .$candidate->id.'.'
                        );

                        report($e);
                    }
                }
            }
        );

        $this->info('MODE: RECOVERY');
        $this->line('RECOVERED: '.$stats['recovered']);
        $this->line('SKIPPED: '.$stats['skipped']);
        $this->line('ERRORS: '.$stats['errors']);

        return $stats['errors'] > 0
            ? self::FAILURE
            : self::SUCCESS;
    }

    private function recoverOne(int $logId, $cutoff): string
    {
        return DB::transaction(function () use ($logId, $cutoff) {
            // Read candidate without a lock to determine lock order.
            $candidateLog = AIGenerationLog::query()
                ->whereKey($logId)
                ->first();

            if (!$candidateLog) {
                return 'skipped';
            }

            $now = now();

            // Legacy logs are not associated with generation jobs.
            if ($candidateLog->generation_job_id === null) {
                $log = AIGenerationLog::query()
                    ->whereKey($logId)
                    ->lockForUpdate()
                    ->first();

                if (
                    !$log
                    || !$log->isProcessing()
                    || $log->started_at->gt($cutoff)
                ) {
                    return 'skipped';
                }

                $log->status = AIGenerationLog::STATUS_FAILED;
                $log->error_type = self::STALE_ERROR_TYPE;
                $log->error_message = self::STALE_ERROR_MESSAGE;
                $log->duration_ms = max(
                    0,
                    (int) $log->started_at->diffInMilliseconds($now)
                );
                $log->completed_at = $now;
                $log->save();

                return 'recovered';
            }

            // Lock order for linked jobs: content -> job -> log.
            $candidateJob = AIGenerationJob::query()
                ->whereKey($candidateLog->generation_job_id)
                ->first();

            if (!$candidateJob) {
                return 'skipped';
            }

            $content = Content::query()
                ->whereKey($candidateJob->content_id)
                ->lockForUpdate()
                ->first();

            $job = AIGenerationJob::query()
                ->whereKey($candidateJob->id)
                ->lockForUpdate()
                ->first();

            $log = AIGenerationLog::query()
                ->whereKey($logId)
                ->lockForUpdate()
                ->first();

            if (
                !$content
                || !$job
                || !$log
                || !$log->isProcessing()
                || $log->started_at->gt($cutoff)
                || $job->status !== AIGenerationJob::STATUS_PROCESSING
                || (int) $job->content_id !== (int) $content->id
                || (int) $job->brand_id !== (int) $content->brand_id
                || (int) $log->generation_job_id !== (int) $job->id
                || (int) $log->content_id !== (int) $job->content_id
                || (int) $log->brand_id !== (int) $job->brand_id
                || (int) $log->user_id !== (int) $job->user_id
                || strtolower((string) $log->provider) !== strtolower((string) $job->provider)
                || (string) $log->model !== (string) $job->model
                || (string) $log->workflow_version !== (string) $job->workflow_version
                || (int) $log->attempt_number !== (int) $job->attempts
                || $job->content_version_id !== null
                || $job->completed_at !== null
                || $job->next_retry_at !== null
            ) {
                return 'skipped';
            }

            // Do not interfere with a claim that is still valid.
            if (
                $job->claim_expires_at !== null
                && $job->claim_expires_at->gt($now)
            ) {
                return 'skipped';
            }

            $durationMs = max(
                0,
                (int) $log->started_at->diffInMilliseconds($now)
            );

            // Update log and job in the same transaction.
            $log->status = AIGenerationLog::STATUS_FAILED;
            $log->error_type = self::STALE_ERROR_TYPE;
            $log->error_message = self::STALE_ERROR_MESSAGE;
            $log->duration_ms = $durationMs;
            $log->completed_at = $now;
            $log->save();

            $job->status = AIGenerationJob::STATUS_FAILED;
            $job->completed_at = $now;
            $job->last_http_status = $log->http_status;
            $job->last_error_type = self::STALE_ERROR_TYPE;
            $job->last_error_message = self::STALE_ERROR_MESSAGE;
            $job->next_retry_at = null;
            $job->claim_token = null;
            $job->claim_expires_at = null;

            $metadata = $job->metadata ?? [];

            $metadata['last_failure'] = [
                'attempt_number' => $job->attempts,
                'request_id' => $log->request_id,
                'error_type' => self::STALE_ERROR_TYPE,
                'reason' => 'stale_recovery',
                'completed_at' => $now->toIso8601String(),
            ];

            $job->metadata = $metadata;
            $job->save();

            return 'recovered';
        }, 3);
    }
}
