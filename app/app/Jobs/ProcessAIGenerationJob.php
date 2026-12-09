<?php

namespace App\Jobs;

use App\Exceptions\AI\AIRequestException;
use App\Models\Content;
use App\Services\AI\AICooldownService;
use App\Services\AI\AIContentOutputValidator;
use App\Services\AI\AIGenerationJobService;
use App\Services\AI\N8nContentClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProcessAIGenerationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;
    public int $timeout = 150;
    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $generationJobId
    ) {
        $this->onConnection('redis-ai');
        $this->onQueue('ai-generation');
    }

    public function handle(
        AIGenerationJobService $jobs,
        AICooldownService $cooldown,
        N8nContentClient $client,
        AIContentOutputValidator $validator
    ): void {
        $claimed = $jobs->claimJob($this->generationJobId);

        if (!$claimed) {
            return;
        }

        $claimToken = (string) $claimed->claim_token;
        $log = null;
        $metadata = [];
        $stage = 'pre_attempt';
        $startedAt = hrtime(true);

        try {
            if ($cooldown->isCoolingDown(
                $claimed->provider,
                $claimed->model
            )) {
                $deferred = $jobs->deferForCooldown(
                    $claimed->id,
                    $claimToken
                );

                if ($deferred !== null) {
                    return;
                }
            }

            $log = $jobs->beginAttempt(
                $claimed->id,
                $claimToken
            );

            $stage = 'request';

            $content = Content::query()->findOrFail(
                $claimed->content_id
            );

            $response = $client->generateWithMetadata(
                $content,
                $log->request_id
            );

            $metadata = $response['metadata'] ?? [];

            $stage = 'validation';
            $validationStartedAt = hrtime(true);

            $validated = $validator->validate(
                $content,
                $response['data']
            );

            $metadata['validation_status'] = 'passed';
            $metadata['validation_duration_ms'] =
                $this->elapsedMs($validationStartedAt);
            $metadata['generated_platforms'] =
                array_keys($validated['platform_overrides']);
            $metadata['platform_count'] =
                count($validated['platform_overrides']);
            $metadata['has_reels_script'] = !empty(
                $validated['platform_overrides']
                    ['instagram_reels']['script']
            );
            $metadata['hashtag_count'] =
                count($validated['hashtags']);
            $metadata['generation_duration_ms'] =
                $this->elapsedMs($startedAt);
            $metadata['generated_at'] =
                now()->toIso8601String();

            $stage = 'persistence';

            $versionData = [
                'source' => 'ai',
                'headline' => $validated['headline'],
                'caption' => $validated['caption'],
                'script' => $validated['script'] ?? null,
                'visual_brief' => $validated['visual_brief'],
                'call_to_action' => $validated['call_to_action'],
                'hashtags' => $validated['hashtags'],
                'platform_overrides' => $validated['platform_overrides'],
                'ai_metadata' => $metadata,
                'language' => $validated['language'],
            ];

            $jobs->finalizeSuccess(
                $claimed->id,
                $claimToken,
                $log->id,
                $versionData,
                $metadata,
                $this->elapsedMs($startedAt)
            );

        } catch (Throwable $error) {
            $durationMs = $this->elapsedMs($startedAt);

            if (!$log) {
                $errorType = $error instanceof ValidationException
                    && array_key_exists('content', $error->errors())
                    ? 'content_locked'
                    : 'unexpected_error';

                $jobs->finalizePreAttemptFailure(
                    $claimed->id,
                    $claimToken,
                    $errorType
                );

                return;
            }

            $errorType = $this->classifyError($error, $stage);

            if ($error instanceof AIRequestException) {
                $metadata = array_replace(
                    $metadata,
                    $error->metadata
                );

                $scheduled = $jobs->scheduleRetry(
                    $claimed->id,
                    $claimToken,
                    $log->id,
                    $error,
                    $durationMs
                );

                if ($scheduled !== null) {
                    $retryDelay = $scheduled->metadata['last_retry']['delay_seconds'] ?? null;

                    if (is_int($retryDelay) && $retryDelay >= 1 && $retryDelay <= 900) {
                        try {
                            $cooldown->activate(
                                $claimed->provider,
                                $claimed->model,
                                $retryDelay
                            );
                        } catch (Throwable $cooldownError) {
                            Log::error('AI retry scheduled but cooldown activation failed.', [
                                'job_id' => $claimed->id,
                                'error_type' => get_class($cooldownError),
                            ]);
                        }
                    }

                    return;
                }
            }

            $safeMetadata = [
                'request_id' => $log->request_id,
                'provider' => $claimed->provider,
                'model' => $claimed->model,
                'model_source' => $metadata['model_source'] ?? 'configured',
                'workflow_version' => $claimed->workflow_version,
                'http_status' => $error instanceof AIRequestException
                    ? $error->httpStatus
                    : ($metadata['http_status'] ?? null),
                'generation_duration_ms' => $durationMs,
            ];

            if ($errorType === 'validation_error') {
                $safeMetadata['validation_status'] = 'failed';
            }

            $jobs->finalizeFailure(
                $claimed->id,
                $claimToken,
                $log->id,
                $errorType,
                $durationMs,
                $safeMetadata['http_status'],
                $safeMetadata
            );

            Log::warning('AI generation job finalized as failed.', [
                'job_id' => $claimed->id,
                'log_id' => $log->id,
                'error_type' => $errorType,
            ]);
        }
    }

    private function classifyError(
        Throwable $error,
        string $stage
    ): string {
        if ($error instanceof AIRequestException) {
            return $error->errorType;
        }

        if ($error instanceof ValidationException) {
            if ($stage === 'validation') {
                return 'validation_error';
            }

            if (
                $stage === 'persistence'
                && array_key_exists('content', $error->errors())
            ) {
                return 'content_locked';
            }

            return 'unexpected_error';
        }

        return $stage === 'persistence'
            ? 'database_error'
            : 'unexpected_error';
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round(
            (hrtime(true) - $startedAt) / 1000000
        );
    }
}
