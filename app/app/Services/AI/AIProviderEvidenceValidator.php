<?php

declare(strict_types=1);

namespace App\Services\AI;

final class AIProviderEvidenceValidator
{
    public const SCHEMA_VERSION = '1.0';

    public const SOURCE = 'provider_http_response';

    public const MAX_RETRY_AFTER_SECONDS = 900;

    private const EVIDENCE_FIELDS = [
        'schema_version',
        'source',
        'http_status',
        'provider_error_code',
        'provider_error_status',
        'rejection_confirmed',
        'temporary_rate_limit',
        'retry_after_seconds',
    ];

    public function validate(
        mixed $response,
        mixed $httpStatus,
        string $requestId
    ): ?array {

        // Only explicitly supported HTTP errors.
        if ($httpStatus !== 503) {
            return null;
        }

        // Validate the locally expected request UUID.
        if (
            preg_match(
                '/\A[0-9a-f]{8}-[0-9a-f]{4}-'
                .'[0-9a-f]{4}-[0-9a-f]{4}-'
                .'[0-9a-f]{12}\z/i',
                $requestId
            ) !== 1
        ) {
            return null;
        }

        if (!$this->isRecord($response)) {
            return null;
        }

        // Reject contradictory or unexpected envelopes.
        if (!$this->hasExactFields($response, [
            'error',
            'metadata',
            'provider_evidence',
        ])) {
            return null;
        }

        $error = $response['error'];
        $metadata = $response['metadata'];
        $evidence = $response['provider_evidence'];

        if (
            !$this->isRecord($error)
            || !$this->isRecord($metadata)
            || !$this->isRecord($evidence)
        ) {
            return null;
        }

        if (!$this->hasExactFields($error, [
            'type',
            'message',
        ])) {
            return null;
        }

        if (
            $error['type'] !== 'service_unavailable'
            || $error['message']
                !== 'AI provider temporarily unavailable.'
        ) {
            return null;
        }

        // Correlate response with the original request.
        if (!$this->hasExactFields($metadata, [
            'schema_version',
            'request_id',
            'provider',
            'model',
            'workflow_version',
        ])) {
            return null;
        }

        if (
            $metadata['schema_version']
                !== self::SCHEMA_VERSION
            || $metadata['request_id'] !== $requestId
            || $metadata['provider']
                !== N8nContentClient::PROVIDER
            || $metadata['model']
                !== N8nContentClient::MODEL
            || $metadata['workflow_version']
                !== N8nContentClient::WORKFLOW_VERSION
        ) {
            return null;
        }

        // Require all evidence fields.
        // Unknown fields are rejected.
        if (!$this->hasExactFields(
            $evidence,
            self::EVIDENCE_FIELDS
        )) {
            return null;
        }

        // Strict comparisons prevent type coercion.
        if (
            $evidence['schema_version']
                !== self::SCHEMA_VERSION
            || $evidence['source'] !== self::SOURCE
            || $evidence['http_status'] !== $httpStatus
            || $evidence['provider_error_code'] !== 503
            || $evidence['provider_error_status']
                !== 'UNAVAILABLE'
            || $evidence['rejection_confirmed'] !== true
            || $evidence['temporary_rate_limit'] !== false
        ) {
            return null;
        }

        $retryAfter = $evidence['retry_after_seconds'];

        if (
            $retryAfter !== null
            && (
                !is_int($retryAfter)
                || $retryAfter < 0
                || $retryAfter
                    > self::MAX_RETRY_AFTER_SECONDS
            )
        ) {
            return null;
        }

        // Return only explicitly validated fields.
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'source' => self::SOURCE,
            'http_status' => 503,
            'provider_error_code' => 503,
            'provider_error_status' => 'UNAVAILABLE',
            'rejection_confirmed' => true,
            'temporary_rate_limit' => false,
            'retry_after_seconds' => $retryAfter,
        ];
    }

    private function isRecord(mixed $value): bool
    {
        return is_array($value)
            && !array_is_list($value);
    }

    private function hasExactFields(
        array $value,
        array $expected
    ): bool {

        if (count($value) !== count($expected)) {
            return false;
        }

        foreach ($expected as $field) {
            if (!array_key_exists($field, $value)) {
                return false;
            }
        }

        return true;
    }
}
