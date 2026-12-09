<?php

namespace App\Exceptions\AI;

use RuntimeException;
use Throwable;

class AIRequestException extends RuntimeException
{
    public function __construct(
        public readonly string $errorType,
        public readonly ?int $httpStatus = null,
        public readonly array $metadata = [],
        ?Throwable $previous = null,
        public readonly ?array $providerEvidence = null
    ) {
        parent::__construct(
            match ($errorType) {
                'timeout' =>
                    'AI request timed out.',
                'connection_error' =>
                    'AI connection failed.',
                'rate_limit' =>
                    'AI rate limit reached.',
                'authentication_error' =>
                    'AI authentication failed.',
                'bad_request' =>
                    'Invalid AI request.',
                'service_unavailable' =>
                    'AI provider temporarily unavailable.',
                'invalid_response' =>
                    'AI returned an invalid response.',
                'http_error' =>
                    'AI endpoint returned an HTTP error.',
                default =>
                    'Unexpected AI request error.',
            },
            $httpStatus ?? 0,
            $previous
        );
    }

    public static function fromHttpStatus(
        int $status,
        array $metadata = [],
        ?array $providerEvidence = null
    ): self {
        $errorType = match ($status) {
            400 => 'bad_request',
            401, 403 => 'authentication_error',
            408, 504 => 'timeout',
            429 => 'rate_limit',
            503 => 'service_unavailable',
            default => 'http_error',
        };

        return new self(
            $errorType,
            $status,
            $metadata,
            null,
            $providerEvidence
        );
    }
}
