<?php

namespace App\Services\AI;

use App\Models\AIGenerationJob;
use App\Models\AIGenerationLog;
use App\Models\Brand;
use App\Models\Content;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AIGenerationJobService
{
    public const JOB_LIFETIME_MINUTES = 30;

    public const CLAIM_TTL_SECONDS = 180;

    public const LOCKED_CONTENT_STATUSES = [
        'approved',
        'scheduled',
        'published',
    ];

    public function createJob(
        int $contentId,
        ?int $userId = null
    ): AIGenerationJob {

        return DB::transaction(function () use (
            $contentId,
            $userId
        ) {

            $content = Content::query()
                ->whereKey($contentId)
                ->lockForUpdate()
                ->first();

            if (!$content) {
                throw ValidationException::withMessages([
                    'content' => 'Konten tidak ditemukan.',
                ]);
            }

            if (in_array(
                $content->status,
                self::LOCKED_CONTENT_STATUSES,
                true
            )) {
                throw ValidationException::withMessages([
                    'content' =>
                        'Konten dengan status ini tidak dapat direvisi.',
                ]);
            }

            $brand = Brand::query()
                ->whereKey($content->brand_id)
                ->first();

            if (!$brand || !$brand->is_active) {
                throw ValidationException::withMessages([
                    'brand' =>
                        'Brand tidak ditemukan atau tidak aktif.',
                ]);
            }

            if (
                $userId !== null
                && !User::query()->whereKey($userId)->exists()
            ) {
                throw ValidationException::withMessages([
                    'user' => 'User tidak ditemukan.',
                ]);
            }

            $activeJobExists = AIGenerationJob::query()
                ->forContent($content->id)
                ->active()
                ->exists();

            if ($activeJobExists) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Konten masih memiliki AI generation job aktif.',
                ]);
            }

            $queuedAt = now();

            $deadlineAt = $queuedAt
                ->copy()
                ->addMinutes(self::JOB_LIFETIME_MINUTES);

            return AIGenerationJob::create([
                'job_uuid' => (string) Str::uuid(),

                'content_id' => $content->id,

                'brand_id' => $brand->id,

                'user_id' => $userId,

                'provider' => N8nContentClient::PROVIDER,

                'model' => N8nContentClient::MODEL,

                'workflow_version' =>
                    N8nContentClient::WORKFLOW_VERSION,

                'queued_at' => $queuedAt,

                'deadline_at' => $deadlineAt,
            ]);

        }, 3);
    }


    /**
     * Finalize a claimed job that failed before creating an attempt log.
     */
    public function finalizePreAttemptFailure(
        int $jobId,
        string $claimToken,
        string $errorType
    ): AIGenerationJob {
        $safeErrors = [
            'content_locked' => 'Content cannot be revised.',
            'validation_error' => 'AI generation validation failed.',
            'database_error' => 'AI generation could not be started.',
            'budget_exceeded' => 'AI budget limit reached.',
            'unexpected_error' => 'Unexpected AI generation error.',
        ];

        if (!isset($safeErrors[$errorType])) {
            $errorType = 'unexpected_error';
        }

        return DB::transaction(function () use (
            $jobId, $claimToken, $errorType, $safeErrors
        ) {
            $candidate = AIGenerationJob::query()
                ->whereKey($jobId)
                ->first();

            if (!$candidate) {
                throw ValidationException::withMessages([
                    'generation_job' => 'Generation job tidak ditemukan.',
                ]);
            }

            $content = Content::query()
                ->whereKey($candidate->content_id)
                ->lockForUpdate()
                ->first();

            $job = AIGenerationJob::query()
                ->whereKey($jobId)
                ->lockForUpdate()
                ->first();

            if (!$job || !$content) {
                throw ValidationException::withMessages([
                    'generation_job' => 'Generation job atau content tidak ditemukan.',
                ]);
            }

            $this->validateClaimOwnership($job, $claimToken);

            if (
                (int) $content->id !== (int) $job->content_id
                || (int) $content->brand_id !== (int) $job->brand_id
                || $job->content_version_id !== null
                || $job->completed_at !== null
                || $job->next_retry_at !== null
            ) {
                throw ValidationException::withMessages([
                    'generation_job' => 'State pre-attempt tidak valid.',
                ]);
            }

            $metadata = $job->metadata ?? [];

            if (
                ($metadata['last_attempt_claim_hash'] ?? null)
                === hash('sha256', $claimToken)
            ) {
                throw ValidationException::withMessages([
                    'attempt' => 'Attempt sudah dimulai; gunakan finalisasi log.',
                ]);
            }

            $logs = $job->generationLogs()
                ->orderBy('attempt_number')
                ->lockForUpdate()
                ->get();

            $expected = $job->attempts === 0
                ? []
                : range(1, $job->attempts);

            if (
                $logs->count() !== $job->attempts
                || $logs->pluck('attempt_number')->all() !== $expected
                || $logs->contains(fn ($log) => !$log->isFailed())
            ) {
                throw ValidationException::withMessages([
                    'attempt' => 'Riwayat attempt tidak konsisten.',
                ]);
            }

            $this->validateClaimOwnership($job, $claimToken);

            $now = now();

            $job->status = AIGenerationJob::STATUS_FAILED;
            $job->completed_at = $now;
            $job->last_http_status = null;
            $job->last_error_type = $errorType;
            $job->last_error_message = $safeErrors[$errorType];
            $job->next_retry_at = null;
            $job->claim_token = null;
            $job->claim_expires_at = null;

            $metadata['last_failure'] = [
                'attempt_number' => $job->attempts,
                'error_type' => $errorType,
                'reason' => 'pre_attempt_failure',
                'completed_at' => $now->toIso8601String(),
            ];

            $job->metadata = $metadata;
            $job->save();

            return $job->refresh();
        }, 3);
    }

    public function claimJob(
        int $jobId
    ): ?AIGenerationJob {

        return DB::transaction(function () use ($jobId) {

            $job = AIGenerationJob::query()
                ->whereKey($jobId)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                return null;
            }

            $now = now();

            $claimableStatuses = [
                AIGenerationJob::STATUS_QUEUED,
                AIGenerationJob::STATUS_RETRY_WAIT,
                AIGenerationJob::STATUS_COOLDOWN_WAIT,
            ];

            if (!in_array(
                $job->status,
                $claimableStatuses,
                true
            )) {
                return null;
            }

            if (
                $job->deadline_at === null
                || $job->deadline_at->lte($now)
                || !$job->hasRemainingAttempts()
            ) {
                return null;
            }

            if (
                $job->claim_token !== null
                || $job->claim_expires_at !== null
            ) {
                return null;
            }

            if (in_array($job->status, [
                AIGenerationJob::STATUS_RETRY_WAIT,
                AIGenerationJob::STATUS_COOLDOWN_WAIT,
            ], true)) {

                if (
                    $job->next_retry_at === null
                    || $job->next_retry_at->gt($now)
                ) {
                    return null;
                }
            }

            $claimExpiresAt = $now->copy()
                ->addSeconds(self::CLAIM_TTL_SECONDS);

            if ($job->deadline_at->lt($claimExpiresAt)) {
                return null;
            }

            $job->status =
                AIGenerationJob::STATUS_PROCESSING;

            $job->claim_token =
                (string) Str::uuid();

            $job->claim_expires_at =
                $claimExpiresAt;

            $job->started_at =
                $job->started_at ?? $now;

            $job->next_retry_at = null;

            $job->save();

            return $job->refresh();

        }, 3);
    }

    public function beginAttempt(
        int $jobId,
        string $claimToken
    ): AIGenerationLog {

        return DB::transaction(function () use (
            $jobId,
            $claimToken
        ) {

            $candidate = AIGenerationJob::query()
                ->whereKey($jobId)
                ->first();

            if (!$candidate) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Generation job tidak ditemukan.',
                ]);
            }

            $content = Content::query()
                ->whereKey($candidate->content_id)
                ->lockForUpdate()
                ->first();

            $job = AIGenerationJob::query()
                ->whereKey($jobId)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Generation job tidak ditemukan.',
                ]);
            }

            $this->validateClaimOwnership(
                $job,
                $claimToken
            );

            if (
                !$content
                || $content->id !== $job->content_id
                || $content->brand_id !== $job->brand_id
            ) {
                throw ValidationException::withMessages([
                    'content' =>
                        'Konten tidak ditemukan atau tidak sesuai.',
                ]);
            }

            if (in_array(
                $content->status,
                self::LOCKED_CONTENT_STATUSES,
                true
            )) {
                throw ValidationException::withMessages([
                    'content' =>
                        'Konten dengan status ini tidak dapat direvisi.',
                ]);
            }

            $brand = Brand::query()
                ->whereKey($job->brand_id)
                ->lockForUpdate()
                ->first();

            if (!$brand || !$brand->is_active) {
                throw ValidationException::withMessages([
                    'brand' =>
                        'Brand tidak ditemukan atau tidak aktif.',
                ]);
            }

            if (
                $job->provider !== N8nContentClient::PROVIDER
                || $job->model !== N8nContentClient::MODEL
                || $job->workflow_version
                    !== N8nContentClient::WORKFLOW_VERSION
            ) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Konfigurasi AI generation tidak sesuai.',
                ]);
            }

            if (!$job->hasRemainingAttempts()) {
                throw ValidationException::withMessages([
                    'attempt' =>
                        'Batas maksimum attempt telah tercapai.',
                ]);
            }

            $metadata = $job->metadata ?? [];

            $claimHash = hash(
                'sha256',
                $claimToken
            );

            if (
                ($metadata['last_attempt_claim_hash'] ?? null)
                === $claimHash
            ) {
                throw ValidationException::withMessages([
                    'attempt' =>
                        'Execution claim sudah digunakan.',
                ]);
            }

            $logs = $job->generationLogs()->orderBy("attempt_number")->get();

            if (
                $logs->count() !== $job->attempts
                || $logs->contains(
                    fn ($log) => !$log->isFailed()
                )
                || $logs->pluck('attempt_number')->all()
                    !== (
                        $job->attempts === 0
                            ? []
                            : range(1, $job->attempts)
                    )
            ) {
                throw ValidationException::withMessages([
                    'attempt' =>
                        'Riwayat generation attempt tidak konsisten.',
                ]);
            }

            // Revalidate after acquiring all database locks.
            $this->validateClaimOwnership(
                $job,
                $claimToken
            );

            // Reserve sufficient time for request and persistence.
            if (
                $job->claim_expires_at->lt(
                    now()->addSeconds(150)
                )
            ) {
                throw ValidationException::withMessages([
                    'claim' =>
                        'Sisa waktu execution claim tidak mencukupi.',
                ]);
            }

            $attemptNumber = $job->attempts + 1;

            $metadata['last_attempt_claim_hash'] =
                $claimHash;

            $job->attempts = $attemptNumber;

            $job->metadata = $metadata;

            $job->save();

            return app(
                AIGenerationLogService::class
            )->startForJob(
                $job,
                $attemptNumber
            );

        }, 3);
    }


    public function deferForCooldown(
        int $jobId,
        ?string $claimToken = null
    ): ?AIGenerationJob {

        return DB::transaction(function () use (
            $jobId,
            $claimToken
        ) {

            $job = AIGenerationJob::query()
                ->whereKey($jobId)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Generation job tidak ditemukan.',
                ]);
            }

            if (
                !$job->isActive()
                || $job->isExpired()
                || !$job->hasRemainingAttempts()
            ) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Generation job tidak dapat ditunda.',
                ]);
            }

            if (
                $job->provider !== N8nContentClient::PROVIDER
                || $job->model !== N8nContentClient::MODEL
                || $job->workflow_version
                    !== N8nContentClient::WORKFLOW_VERSION
            ) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Konfigurasi AI generation tidak sesuai.',
                ]);
            }

            if (
                $job->status
                === AIGenerationJob::STATUS_PROCESSING
            ) {

                $this->validateClaimOwnership(
                    $job,
                    $claimToken ?? ''
                );

                if (
                    ($job->metadata[
                        'last_attempt_claim_hash'
                    ] ?? null)
                    === hash('sha256', $claimToken ?? '')
                ) {
                    throw ValidationException::withMessages([
                        'attempt' =>
                            'Attempt sudah dimulai.',
                    ]);
                }

            } elseif (
                $claimToken !== null
                || $job->claim_token !== null
                || $job->claim_expires_at !== null
            ) {
                throw ValidationException::withMessages([
                    'claim' =>
                        'Execution claim tidak sesuai.',
                ]);
            }

            $logs = $job->generationLogs()->orderBy("attempt_number")->get();

            $expectedAttempts = $job->attempts === 0
                ? []
                : range(1, $job->attempts);

            if (
                $logs->count() !== $job->attempts
                || $logs->contains(
                    fn ($log) => !$log->isFailed()
                )
                || $logs->pluck('attempt_number')->all()
                    !== $expectedAttempts
            ) {
                throw ValidationException::withMessages([
                    'attempt' =>
                        'Riwayat generation attempt tidak konsisten.',
                ]);
            }

            $remaining = app(
                AICooldownService::class
            )->remainingSeconds(
                $job->provider,
                $job->model
            );

            if (
                $remaining < 0
                || $remaining
                    > AIRetryPolicyService::MAX_RETRY_DELAY
            ) {
                throw new \RuntimeException(
                    'Invalid AI cooldown remaining duration.'
                );
            }

            if (
                $job->status
                === AIGenerationJob::STATUS_PROCESSING
            ) {
                $this->validateClaimOwnership(
                    $job,
                    $claimToken ?? ''
                );
            }

            if ($job->isExpired()) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Generation job sudah kedaluwarsa.',
                ]);
            }

            if ($remaining === 0) {
                return null;
            }

            $nextRetryAt = now()
                ->addSeconds($remaining);

            if (
                $job->next_retry_at !== null
                && $job->next_retry_at->gt($nextRetryAt)
            ) {
                $nextRetryAt = $job->next_retry_at->copy();
            }

            $requiredDeadline = $nextRetryAt
                ->copy()
                ->addSeconds(self::CLAIM_TTL_SECONDS);

            if (
                $job->deadline_at === null
                || $job->deadline_at->lt($requiredDeadline)
            ) {
                throw ValidationException::withMessages([
                    'deadline' =>
                        'Sisa waktu job tidak mencukupi untuk cooldown.',
                ]);
            }

            $job->status =
                AIGenerationJob::STATUS_COOLDOWN_WAIT;

            $job->next_retry_at = $nextRetryAt;

            $job->claim_token = null;

            $job->claim_expires_at = null;

            $job->save();

            return $job->refresh();

        }, 3);
    }


    public function scheduleRetry(
        int $jobId,
        string $claimToken,
        int $logId,
        \App\Exceptions\AI\AIRequestException $error,
        int $durationMs,
        bool $providerRejectionConfirmed = false,
        bool $temporaryRateLimit = false,
        ?int $retryAfterSeconds = null
    ): ?AIGenerationJob {

        return DB::transaction(function () use (
            $jobId,
            $claimToken,
            $logId,
            $error,
            $durationMs,
        ) {

            $job = AIGenerationJob::query()
                ->whereKey($jobId)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Generation job tidak ditemukan.',
                ]);
            }

            $this->validateClaimOwnership(
                $job,
                $claimToken
            );

            if (
                $job->provider !== N8nContentClient::PROVIDER
                || $job->model !== N8nContentClient::MODEL
                || $job->workflow_version
                    !== N8nContentClient::WORKFLOW_VERSION
            ) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'Konfigurasi AI generation tidak sesuai.',
                ]);
            }

            if (
                $job->attempts < 1
                || ($job->metadata[
                    'last_attempt_claim_hash'
                ] ?? null) !== hash('sha256', $claimToken)
            ) {
                throw ValidationException::withMessages([
                    'attempt' =>
                        'Execution claim belum memulai attempt.',
                ]);
            }

            if (
                $job->content_version_id !== null
                || $job->completed_at !== null
                || $job->next_retry_at !== null
            ) {
                throw ValidationException::withMessages([
                    'generation_job' =>
                        'State generation job tidak konsisten.',
                ]);
            }

            $logs = $job->generationLogs()
                ->orderBy("attempt_number")
                ->lockForUpdate()
                ->get();

            if (
                $logs->count() !== $job->attempts
                || $logs->pluck('attempt_number')->all()
                    !== range(1, $job->attempts)
            ) {
                throw ValidationException::withMessages([
                    'attempt' =>
                        'Riwayat generation attempt tidak konsisten.',
                ]);
            }

            $log = $logs->last();

            if (
                !$log
                || $log->id !== $logId
                || !$log->isProcessing()
                || $log->completed_at !== null
                || $log->content_version_id !== null
                || $log->started_at === null
                || $log->attempt_number !== $job->attempts
                || $log->generation_job_id !== $job->id
                || $log->content_id !== $job->content_id
                || $log->brand_id !== $job->brand_id
                || $log->user_id !== $job->user_id
                || $log->provider !== $job->provider
                || $log->model !== $job->model
                || $log->workflow_version
                    !== $job->workflow_version
            ) {
                throw ValidationException::withMessages([
                    'attempt' =>
                        'Generation attempt tidak valid.',
                ]);
            }

            foreach ($logs as $previousLog) {

                if ($previousLog->id === $log->id) {
                    continue;
                }

                if (
                    !$previousLog->isFailed()
                    || $previousLog->completed_at === null
                    || $previousLog->content_version_id !== null
                ) {
                    throw ValidationException::withMessages([
                        'attempt' =>
                            'Previous generation attempt tidak valid.',
                    ]);
                }
            }

            if (
                $durationMs < 0
                || $durationMs > 2147483647
                || (
                    $error->httpStatus !== null
                    && (
                        $error->httpStatus < 100
                        || $error->httpStatus > 599
                    )
                )
            ) {
                throw ValidationException::withMessages([
                    'error' =>
                        'Informasi AI request error tidak valid.',
                ]);
            }

            // Bind error information to the current request.
            $requestId = $error->metadata['request_id'] ?? null;

            if ($requestId !== $log->request_id) {
                throw ValidationException::withMessages([
                    'attempt' =>
                        'AI request ID tidak sesuai.',
                ]);
            }

            $this->validateClaimOwnership(
                $job,
                $claimToken
            );

            // Revalidate provider evidence against persisted request data.
            // Legacy caller-supplied retry flags are intentionally ignored.
            $providerResponse = [
                'error' => [
                    'type' => 'service_unavailable',
                    'message' => 'AI provider temporarily unavailable.',
                ],
                'metadata' => [
                    'schema_version' => AIProviderEvidenceValidator::SCHEMA_VERSION,
                    'request_id' => $log->request_id,
                    'provider' => $job->provider,
                    'model' => $job->model,
                    'workflow_version' => $job->workflow_version,
                ],
                'provider_evidence' => $error->providerEvidence,
            ];

            $validatedEvidence = app(
                AIProviderEvidenceValidator::class
            )->validate(
                $providerResponse,
                $error->httpStatus,
                $log->request_id
            );

            if (
                $error->errorType !== 'service_unavailable'
                || $validatedEvidence === null
                || $validatedEvidence['rejection_confirmed'] !== true
                || !$job->hasRemainingAttempts()
            ) {
                return null;
            }

            $decision = app(
                AIRetryPolicyService::class
            )->evaluate(
                $error->errorType,
                $error->httpStatus,
                $job->attempts,
                $validatedEvidence['retry_after_seconds'],
                $validatedEvidence['temporary_rate_limit']
            );

            if (($decision['retryable'] ?? false) !== true) {
                return null;
            }

            $delay = $decision['delay_seconds'] ?? null;

            if (
                !is_int($delay)
                || $delay < 1
                || $delay > AIRetryPolicyService::MAX_RETRY_DELAY
                || ($decision['next_attempt'] ?? null)
                    !== $job->attempts + 1
            ) {
                throw new \LogicException(
                    'Invalid AI retry policy decision.'
                );
            }

            $nextRetryAt = now()->addSeconds($delay);

            $requiredDeadline = $nextRetryAt
                ->copy()
                ->addSeconds(self::CLAIM_TTL_SECONDS);

            if (
                $job->deadline_at === null
                || $job->deadline_at->lt($requiredDeadline)
            ) {
                return null;
            }

            // Build trusted metadata from persisted records.
            // Never persist raw provider response or exception text.
            $safeMetadata = [
                'schema_version' => '1.0',
                'request_id' => $log->request_id,
                'provider' => $job->provider,
                'model' => $job->model,
                'model_source' => $log->model_source,
                'workflow_version' => $job->workflow_version,
                'content_id' => $job->content_id,
                'brand_id' => $job->brand_id,
                'http_status' => $error->httpStatus,
                'duration_ms' => $durationMs,
                'completed_at' => now()->toIso8601String(),
            ];

            $this->validateClaimOwnership(
                $job,
                $claimToken
            );

            $failedLog = app(
                AIGenerationLogService::class
            )->fail(
                $log,
                $error->errorType,
                $durationMs,
                $error->httpStatus,
                $safeMetadata
            );

            if (
                !$failedLog->isFailed()
                || $failedLog->id !== $logId
                || $failedLog->completed_at === null
                || $failedLog->content_version_id !== null
            ) {
                throw new \LogicException(
                    'AI attempt finalization failed.'
                );
            }

            // Revalidate after log persistence.
            // Any failure here rolls back the log update.
            $this->validateClaimOwnership(
                $job,
                $claimToken
            );

            $nextRetryAt = now()->addSeconds($delay);

            if (
                $job->deadline_at->lt(
                    $nextRetryAt->copy()
                        ->addSeconds(self::CLAIM_TTL_SECONDS)
                )
            ) {
                throw ValidationException::withMessages([
                    'deadline' =>
                        'Sisa waktu job tidak mencukupi untuk retry.',
                ]);
            }

            $metadata = $job->metadata ?? [];

            $metadata['last_retry'] = [
                'attempt_number' => $job->attempts,
                'next_attempt' => $job->attempts + 1,
                'delay_seconds' => $delay,
                'reason' => 'temporary_provider_error',
                'provider_rejection_confirmed' =>
                    $validatedEvidence['rejection_confirmed'],
                'temporary_rate_limit' =>
                    $validatedEvidence['temporary_rate_limit'],
                'retry_after_seconds' =>
                    $validatedEvidence['retry_after_seconds'],
                'scheduled_at' => now()->toIso8601String(),
            ];

            $job->status =
                AIGenerationJob::STATUS_RETRY_WAIT;

            $job->last_http_status =
                $failedLog->http_status;

            $job->last_error_type =
                $failedLog->error_type;

            $job->last_error_message =
                $failedLog->error_message;

            $job->next_retry_at = $nextRetryAt;

            $job->claim_token = null;

            $job->claim_expires_at = null;

            $job->metadata = $metadata;

            $job->save();

            return $job->refresh();

        }, 3);
    }


    /**
     * Finalize a successful AI generation atomically.
     */
    public function finalizeSuccess(
        int $jobId,
        string $claimToken,
        int $logId,
        array $versionData,
        array $metadata,
        int $durationMs
    ): AIGenerationJob {
        return DB::transaction(function () use (
            $jobId,
            $claimToken,
            $logId,
            $versionData,
            $metadata,
            $durationMs
        ) {
            // Lock order: content -> job -> log.
            $candidate = AIGenerationJob::query()
                ->whereKey($jobId)
                ->first();

            if (!$candidate) {
                throw ValidationException::withMessages([
                    'generation_job' => 'Generation job tidak ditemukan.',
                ]);
            }

            $content = Content::query()
                ->whereKey($candidate->content_id)
                ->lockForUpdate()
                ->first();

            $job = AIGenerationJob::query()
                ->whereKey($jobId)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                throw ValidationException::withMessages([
                    'generation_job' => 'Generation job tidak ditemukan.',
                ]);
            }

            if (
                !$content ||
                (int) $job->content_id !== (int) $candidate->content_id ||
                (int) $content->id !== (int) $job->content_id ||
                (int) $content->brand_id !== (int) $job->brand_id
            ) {
                throw ValidationException::withMessages([
                    'content' => 'Konten tidak ditemukan atau tidak sesuai.',
                ]);
            }

            $log = $this->lockCurrentAttempt($job, $claimToken, $logId);

            if (
                $durationMs < 0 ||
                $durationMs > 2147483647 ||
                ($metadata['request_id'] ?? null) !== $log->request_id ||
                ($metadata['provider'] ?? null) !== $job->provider ||
                ($metadata['model'] ?? null) !== $job->model ||
                ($metadata['workflow_version'] ?? null) !== $job->workflow_version
            ) {
                throw ValidationException::withMessages([
                    'generation_result' => 'Metadata atau durasi hasil AI tidak valid.',
                ]);
            }


            if (in_array(
                $content->status,
                self::LOCKED_CONTENT_STATUSES,
                true
            )) {
                throw ValidationException::withMessages([
                    'content' => 'Konten tidak dapat direvisi.',
                ]);
            }

            $versionData['source'] = 'ai';
            $versionData['created_by'] = $job->user_id;

            $version = app(
                \App\Services\ContentVersionService::class
            )->create($content, $versionData);

            $completedLog = app(
                AIGenerationLogService::class
            )->succeed(
                $log,
                $version,
                $metadata,
                $durationMs
            );

            if (
                !$completedLog->isSuccessful() ||
                (int) $completedLog->content_version_id !== (int) $version->id
            ) {
                throw new \LogicException(
                    'AI generation log success finalization failed.'
                );
            }

            $this->validateClaimOwnership($job, $claimToken);

            $job->status = AIGenerationJob::STATUS_SUCCESS;
            $job->content_version_id = $version->id;
            $job->completed_at = now();
            $job->last_http_status = $metadata['http_status'] ?? null;
            $job->last_error_type = null;
            $job->last_error_message = null;
            $job->next_retry_at = null;
            $job->claim_token = null;
            $job->claim_expires_at = null;

            $jobMetadata = $job->metadata ?? [];
            $jobMetadata['last_success'] = [
                'attempt_number' => $job->attempts,
                'request_id' => $log->request_id,
                'content_version_id' => $version->id,
                'completed_at' => now()->toIso8601String(),
            ];
            $job->metadata = $jobMetadata;
            $job->save();

            return $job->refresh();
        }, 3);
    }

    /**
     * Finalize a non-retryable or exhausted AI generation failure atomically.
     */
    public function finalizeFailure(
        int $jobId,
        string $claimToken,
        int $logId,
        string $errorType,
        int $durationMs,
        ?int $httpStatus = null,
        array $metadata = []
    ): AIGenerationJob {
        return DB::transaction(function () use (
            $jobId,
            $claimToken,
            $logId,
            $errorType,
            $durationMs,
            $httpStatus,
            $metadata
        ) {
            // Lock order: content -> job -> log.
            $candidate = AIGenerationJob::query()
                ->whereKey($jobId)
                ->first();

            if (!$candidate) {
                throw ValidationException::withMessages([
                    'generation_job' => 'Generation job tidak ditemukan.',
                ]);
            }

            $content = Content::query()
                ->whereKey($candidate->content_id)
                ->lockForUpdate()
                ->first();

            $job = AIGenerationJob::query()
                ->whereKey($jobId)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                throw ValidationException::withMessages([
                    'generation_job' => 'Generation job tidak ditemukan.',
                ]);
            }

            if (
                !$content ||
                (int) $job->content_id !== (int) $candidate->content_id ||
                (int) $content->id !== (int) $job->content_id ||
                (int) $content->brand_id !== (int) $job->brand_id
            ) {
                throw ValidationException::withMessages([
                    'content' => 'Konten tidak ditemukan atau tidak sesuai.',
                ]);
            }

            $log = $this->lockCurrentAttempt($job, $claimToken, $logId);

            if (
                $durationMs < 0 ||
                $durationMs > 2147483647 ||
                ($httpStatus !== null && ($httpStatus < 100 || $httpStatus > 599)) ||
                ($metadata['request_id'] ?? null) !== $log->request_id
            ) {
                throw ValidationException::withMessages([
                    'generation_error' => 'Informasi kegagalan AI tidak valid.',
                ]);
            }

            $failedLog = app(
                AIGenerationLogService::class
            )->fail(
                $log,
                $errorType,
                $durationMs,
                $httpStatus,
                $metadata
            );

            if (
                !$failedLog->isFailed() ||
                $failedLog->completed_at === null ||
                $failedLog->content_version_id !== null
            ) {
                throw new \LogicException(
                    'AI generation log failure finalization failed.'
                );
            }

            $this->validateClaimOwnership($job, $claimToken);

            $job->status = AIGenerationJob::STATUS_FAILED;
            $job->completed_at = now();
            $job->last_http_status = $failedLog->http_status;
            $job->last_error_type = $failedLog->error_type;
            $job->last_error_message = $failedLog->error_message;
            $job->next_retry_at = null;
            $job->claim_token = null;
            $job->claim_expires_at = null;

            $jobMetadata = $job->metadata ?? [];
            $jobMetadata['last_failure'] = [
                'attempt_number' => $job->attempts,
                'request_id' => $log->request_id,
                'error_type' => $failedLog->error_type,
                'completed_at' => now()->toIso8601String(),
            ];
            $job->metadata = $jobMetadata;
            $job->save();

            return $job->refresh();
        }, 3);
    }

    /**
     * Lock and validate the current processing attempt before finalization.
     */
    private function lockCurrentAttempt(
        AIGenerationJob $job,
        string $claimToken,
        int $logId
    ): AIGenerationLog {
        $this->validateClaimOwnership($job, $claimToken);

        if (
            $job->attempts < 1 ||
            ($job->metadata['last_attempt_claim_hash'] ?? null)
                !== hash('sha256', $claimToken) ||
            $job->content_version_id !== null ||
            $job->completed_at !== null ||
            $job->next_retry_at !== null
        ) {
            throw ValidationException::withMessages([
                'generation_job' => 'State generation job tidak konsisten.',
            ]);
        }

        $logs = $job->generationLogs()
            ->orderBy('attempt_number')
            ->lockForUpdate()
            ->get();

        if (
            $logs->count() !== $job->attempts ||
            $logs->pluck('attempt_number')->all() !== range(1, $job->attempts)
        ) {
            throw ValidationException::withMessages([
                'attempt' => 'Riwayat generation attempt tidak konsisten.',
            ]);
        }

        $log = $logs->last();

        if (
            !$log ||
            (int) $log->id !== $logId ||
            !$log->isProcessing() ||
            $log->completed_at !== null ||
            $log->content_version_id !== null ||
            $log->started_at === null ||
            (int) $log->attempt_number !== $job->attempts ||
            (int) $log->generation_job_id !== (int) $job->id ||
            (int) $log->content_id !== (int) $job->content_id ||
            (int) $log->brand_id !== (int) $job->brand_id ||
            $log->user_id !== $job->user_id ||
            $log->provider !== $job->provider ||
            $log->model !== $job->model ||
            $log->workflow_version !== $job->workflow_version
        ) {
            throw ValidationException::withMessages([
                'attempt' => 'Generation attempt tidak valid.',
            ]);
        }

        foreach ($logs as $previousLog) {
            if ((int) $previousLog->id === (int) $log->id) {
                continue;
            }

            if (
                !$previousLog->isFailed() ||
                $previousLog->completed_at === null ||
                $previousLog->content_version_id !== null
            ) {
                throw ValidationException::withMessages([
                    'attempt' => 'Previous generation attempt tidak valid.',
                ]);
            }
        }

        $this->validateClaimOwnership($job, $claimToken);

        return $log;
    }
    private function validateClaimOwnership(
        AIGenerationJob $job,
        string $claimToken
    ): void {

        if (
            !Str::isUuid($claimToken)
            || !$job->hasValidClaim()
            || !hash_equals(
                (string) $job->claim_token,
                $claimToken
            )
            || $job->isExpired()
            || $job->claim_expires_at->gt(
                $job->deadline_at
            )
        ) {
            throw ValidationException::withMessages([
                'claim' =>
                    'Execution claim tidak valid atau kedaluwarsa.',
            ]);
        }
    }
}
