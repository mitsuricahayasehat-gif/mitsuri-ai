<?php

namespace App\Services\AI;

class AIRetryPolicyService
{
    public const MAX_ATTEMPTS = 2;

    // Retained temporarily for backward compatibility.
    public const RATE_LIMIT_DELAY = 60;

    public const SERVICE_UNAVAILABLE_DELAY = 30;
    public const MAX_RETRY_DELAY = 900;

    public function evaluate(
        string $errorType,
        ?int $httpStatus,
        int $attempt,
        ?int $retryAfterSeconds = null,
        bool $temporaryRateLimit = false
    ): array {
        if ($attempt < 1) {
            return $this->deny('invalid_attempt');
        }

        if ($attempt >= self::MAX_ATTEMPTS) {
            return $this->deny('max_attempts_reached');
        }

        if (
            $retryAfterSeconds !== null
            && $retryAfterSeconds < 0
        ) {
            return $this->deny('invalid_retry_after');
        }

        if (
            $retryAfterSeconds !== null
            && $retryAfterSeconds > self::MAX_RETRY_DELAY
        ) {
            return $this->deny('retry_delay_exceeds_limit');
        }

        // Only HTTP 503 with service_unavailable is supported.
        // HTTP 429 and 502 remain non-retryable until
        // dedicated provider evidence validation is implemented.
        if (
            $httpStatus !== 503
            || $errorType !== 'service_unavailable'
        ) {
            return $this->deny('non_retryable_error');
        }

        $delay = max(
            self::SERVICE_UNAVAILABLE_DELAY,
            $retryAfterSeconds ?? 0
        );

        return [
            'retryable' => true,
            'delay_seconds' => $delay,
            'next_attempt' => $attempt + 1,
            'reason' => 'temporary_provider_error',
        ];
    }

    private function deny(string $reason): array
    {
        return [
            'retryable' => false,
            'delay_seconds' => null,
            'next_attempt' => null,
            'reason' => $reason,
        ];
    }
}
