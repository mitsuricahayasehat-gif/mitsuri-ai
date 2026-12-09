<?php

namespace App\Services\AI;

use App\Models\Content;
use App\Models\ContentVersion;
use App\Models\AIGenerationLog;
use App\Models\AIGenerationJob;
use Illuminate\Support\Str;
use Illuminate\Support\Arr;
use LogicException;

class AIGenerationLogService
{
    public function start(
        Content $content,
        string $provider,
        string $model,
        string $workflowVersion,
        ?string $promptVersion = null,
        ?string $requestId = null
    ): AIGenerationLog {

        $requestId ??= (string) Str::uuid();

        if (!Str::isUuid($requestId)) {
            throw new LogicException(
                'Invalid AI request ID.'
            );
        }

        return AIGenerationLog::create([
            'request_id' => $requestId,
            'brand_id' => $content->brand_id,
            'content_id' => $content->id,
            'user_id' => auth()->id(),
            'provider' => $provider,
            'model' => $model,
            'model_source' => 'configured',
            'prompt_version' => $promptVersion,
            'workflow_version' => $workflowVersion,
            'status' => AIGenerationLog::STATUS_PROCESSING,
            'currency' => 'IDR',
            'started_at' => now(),
        ]);
    }

    public function succeed(
        AIGenerationLog $log,
        ContentVersion $version,
        array $metadata,
        int $durationMs
    ): AIGenerationLog {

        if (
            (int) $version->content_id !==
            (int) $log->content_id
        ) {
            throw new LogicException(
                'Content version does not match AI log.'
            );
        }

        if (
            ($metadata['request_id'] ?? null) !==
            $log->request_id
        ) {
            throw new LogicException(
                'AI request ID mismatch.'
            );
        }

        return $this->finish($log, [
            'status' => AIGenerationLog::STATUS_SUCCESS,
            'content_version_id' => $version->id,
            'http_status' => $metadata['http_status'] ?? null,
            'duration_ms' => max(0, $durationMs),
            'model' => $metadata['model'] ?? $log->model,
            'model_source' => $metadata['model_source']
                ?? $log->model_source,
            'input_tokens' => $metadata['input_tokens'] ?? null,
            'output_tokens' => $metadata['output_tokens'] ?? null,
            'total_tokens' => $metadata['total_tokens'] ?? null,
            'estimated_cost' => $metadata['estimated_cost'] ?? null,
            'currency' => $metadata['currency'] ?? 'IDR',
            'prompt_version' => $metadata['prompt_version']
                ?? $log->prompt_version,
            'error_type' => null,
            'error_message' => null,
            'metadata' => $this->safeMetadata($metadata),
            'completed_at' => now(),
        ]);
    }

    public function fail(
        AIGenerationLog $log,
        string $errorType,
        int $durationMs,
        ?int $httpStatus = null,
        array $metadata = []
    ): AIGenerationLog {

        $messages = [
            'timeout' => 'AI request timed out.',
            'connection_error' => 'AI connection failed.',
            'rate_limit' => 'AI rate limit reached.',
            'authentication_error' => 'AI authentication failed.',
            'http_error' => 'AI endpoint returned an HTTP error.',
            'bad_request' => 'Invalid AI request.',
            'service_unavailable' => 'AI provider temporarily unavailable.',
            'invalid_response' => 'AI returned an invalid response.',
            'validation_error' => 'AI output validation failed.',
            'content_locked' => 'Content cannot be revised.',
            'database_error' => 'AI result could not be saved.',
            'budget_exceeded' => 'AI budget limit reached.',
            'unexpected_error' => 'Unexpected AI generation error.',
        ];

        if (!array_key_exists($errorType, $messages)) {
            $errorType = 'unexpected_error';
        }

        return $this->finish($log, [
            'status' => AIGenerationLog::STATUS_FAILED,
            'content_version_id' => null,
            'http_status' => $httpStatus,
            'duration_ms' => max(0, $durationMs),
            'model' => $metadata['model'] ?? $log->model,
            'model_source' => $metadata['model_source']
                ?? $log->model_source,
            'input_tokens' => $metadata['input_tokens'] ?? null,
            'output_tokens' => $metadata['output_tokens'] ?? null,
            'total_tokens' => $metadata['total_tokens'] ?? null,
            'estimated_cost' => $metadata['estimated_cost'] ?? null,
            'currency' => $metadata['currency'] ?? 'IDR',
            'prompt_version' => $metadata['prompt_version']
                ?? $log->prompt_version,
            'error_type' => $errorType,
            'error_message' => $messages[$errorType],
            'metadata' => $this->safeMetadata($metadata),
            'completed_at' => now(),
        ]);
    }

    private function finish(
        AIGenerationLog $log,
        array $data
    ): AIGenerationLog {

        if (isset($data['metadata'])) {
            $data['metadata'] = json_encode(
                $data['metadata'],
                JSON_THROW_ON_ERROR |
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            );
        }

        $updated = AIGenerationLog::query()
            ->whereKey($log->getKey())
            ->where(
                'status',
                AIGenerationLog::STATUS_PROCESSING
            )
            ->update($data);

        if ($updated !== 1) {
            throw new LogicException(
                'AI generation log is already finalized or missing.'
            );
        }

        return $log->refresh();
    }

    private function safeMetadata(
        array $metadata
    ): array {

        return Arr::only($metadata, [
            'schema_version',
            'request_id',
            'provider',
            'model',
            'model_source',
            'workflow_version',
            'prompt_version',
            'content_id',
            'brand_id',
            'campaign_id',
            'campaign_eligible',
            'target_platforms',
            'generated_platforms',
            'platform_count',
            'has_reels_script',
            'hashtag_count',
            'http_status',
            'duration_ms',
            'validation_status',
            'validation_duration_ms',
            'generation_duration_ms',
            'system_prompt_bytes',
            'user_prompt_bytes',
            'response_bytes',
            'input_tokens',
            'output_tokens',
            'total_tokens',
            'thinking_tokens',
            'cached_tokens',
            'finish_reason',
            'estimated_cost',
            'currency',
            'requested_at',
            'completed_at',
            'generated_at',
        ]);
    }

    public function startForJob(
        AIGenerationJob $job,
        int $attemptNumber
    ): AIGenerationLog {

        if (
            \Illuminate\Support\Facades\DB::transactionLevel() < 1
            || !$job->hasValidClaim()
            || $job->isExpired()
            || $attemptNumber < 1
            || $attemptNumber > $job->max_attempts
            || $attemptNumber !== $job->attempts
        ) {
            throw new LogicException(
                'Invalid generation job attempt.'
            );
        }

        $log = new AIGenerationLog([
            'request_id' => (string) Str::uuid(),

            'brand_id' => $job->brand_id,

            'content_id' => $job->content_id,

            'user_id' => $job->user_id,

            'provider' => $job->provider,

            'model' => $job->model,

            'model_source' => 'configured',

            'workflow_version' => $job->workflow_version,

            'status' => AIGenerationLog::STATUS_PROCESSING,

            'currency' => 'IDR',

            'started_at' => now(),
        ]);

        $log->generation_job_id = $job->id;

        $log->attempt_number = $attemptNumber;

        $log->save();

        return $log->refresh();
    }
}
