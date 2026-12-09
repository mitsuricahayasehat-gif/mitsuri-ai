<?php

namespace App\Services\AI;

use App\Models\Content;
use App\Exceptions\AI\AIRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class N8nContentClient
{
    private const WEBHOOK_URL =
        'http://n8n:5678/webhook/mitsuri-ai/generate-content-v3';

    public const PROVIDER = 'google';

    public const MODEL = 'gemini-3.5-flash-lite';

    public const WORKFLOW_VERSION = 'v3';

    public function generate(Content $content): array
    {
        return $this->generateWithMetadata($content)['data'];
    }

    public function generateWithMetadata(
        Content $content,
        ?string $requestId = null
    ): array {

        $requestId ??= (string) Str::uuid();

        if (!Str::isUuid($requestId)) {
            throw new RuntimeException(
                'Invalid AI request ID.'
            );
        }

        $prompt = app(
            ContentPromptBuilder::class
        )->build($content);

        $requestedAt = now()->toIso8601String();

        $startedAt = hrtime(true);

        $metadata = [
            'schema_version' => '1.0',
            'request_id' => $requestId,
            'provider' => self::PROVIDER,
            'model' => self::MODEL,
            'model_source' => 'configured',
            'workflow_version' => self::WORKFLOW_VERSION,
            'prompt_version' =>
                $prompt['context']['prompt_version'] ?? null,
            'content_id' => $content->id,
            'brand_id' => $content->brand_id,
            'campaign_id' =>
                $prompt['context']['campaign']['id'] ?? null,
            'campaign_eligible' =>
                $prompt['context']['campaign']['eligible'] ?? null,
            'target_platforms' =>
                $prompt['context']['content']['target_platforms'] ?? [],
            'http_status' => null,
            'duration_ms' => null,
            'system_prompt_bytes' =>
                strlen($prompt['system_prompt']),
            'user_prompt_bytes' =>
                strlen($prompt['user_prompt']),
            'response_bytes' => null,
            'input_tokens' => null,
            'output_tokens' => null,
            'total_tokens' => null,
            'estimated_cost' => null,
            'currency' => 'IDR',
            'requested_at' => $requestedAt,
            'completed_at' => null,
        ];

        try {

            $response = Http::connectTimeout(10)
                ->timeout(120)
                ->acceptJson()
                ->asJson()
                ->withHeaders([
                    'X-Request-ID' => $requestId
                ])
                ->post(self::WEBHOOK_URL, [
                    'request_id' => $requestId,
                    'content_id' => $content->id,
                    'title' => $content->title,
                    'system_prompt' => $prompt['system_prompt'],
                    'user_prompt' => $prompt['user_prompt'],
                    'context' => $prompt['context'],
                ]);

        } catch (ConnectionException $e) {

            $metadata['duration_ms'] =
                $this->elapsedMs($startedAt);

            $metadata['completed_at'] =
                now()->toIso8601String();

            $message = strtolower($e->getMessage());

            $isTimeout =
                str_contains($message, 'curl error 28') ||
                str_contains($message, 'timed out') ||
                str_contains($message, 'timeout');

            throw new AIRequestException(
                $isTimeout
                    ? 'timeout'
                    : 'connection_error',
                null,
                $metadata
            );
        }

        $metadata['http_status'] =
            $response->status();

        $metadata['duration_ms'] =
            $this->elapsedMs($startedAt);

        $metadata['response_bytes'] =
            strlen($response->body());

        $metadata['completed_at'] =
            now()->toIso8601String();

        if (!$response->successful()) {
            // Validate provider evidence without exposing raw provider errors.
            $providerResponse = json_decode(
                $response->body(),
                true,
                512
            );

            $providerEvidence = app(
                AIProviderEvidenceValidator::class
            )->validate(
                $providerResponse,
                $response->status(),
                $requestId
            );

            throw AIRequestException::fromHttpStatus(
                $response->status(),
                $metadata,
                $providerEvidence
            );
        }

        try {

            $result = json_decode(
                $response->body(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

        } catch (\JsonException $e) {

            throw new AIRequestException(
                'invalid_response',
                $response->status(),
                $metadata
            );
        }

        if (!is_array($result) || array_is_list($result)) {

            throw new AIRequestException(
                'invalid_response',
                $response->status(),
                $metadata
            );
        }

        $data = $result['data'] ?? null;
        $remote = $result['metadata'] ?? null;

        if (
            !is_array($data) ||
            array_is_list($data) ||
            !is_array($remote) ||
            array_is_list($remote)
        ) {
            throw new AIRequestException(
                'invalid_response',
                $response->status(),
                $metadata
            );
        }

        if (
            ($remote['schema_version'] ?? null) !== '1.0' ||
            ($remote['request_id'] ?? null) !== $requestId ||
            ($remote['provider'] ?? null) !== self::PROVIDER ||
            ($remote['model'] ?? null) !== self::MODEL ||
            ($remote['model_source'] ?? null) !== 'provider' ||
            ($remote['workflow_version'] ?? null) !== self::WORKFLOW_VERSION
        ) {
            throw new AIRequestException(
                'invalid_response',
                $response->status(),
                $metadata
            );
        }

        $tokenFields = [
            'input_tokens',
            'output_tokens',
            'total_tokens',
            'thinking_tokens',
            'cached_tokens',
        ];

        foreach ($tokenFields as $field) {
            $value = $remote[$field] ?? null;

            if (
                $value !== null &&
                (!is_int($value) || $value < 0)
            ) {
                throw new AIRequestException(
                    'invalid_response',
                    $response->status(),
                    $metadata
                );
            }
        }

        $input = $remote['input_tokens'] ?? null;
        $output = $remote['output_tokens'] ?? null;
        $total = $remote['total_tokens'] ?? null;
        $cached = $remote['cached_tokens'] ?? null;

        if (
            (
                $total !== null &&
                $input !== null &&
                $total < $input
            ) ||
            (
                $total !== null &&
                $output !== null &&
                $total < $output
            ) ||
            (
                $total !== null &&
                $input !== null &&
                $output !== null &&
                $output > ($total - $input)
            ) ||
            (
                $cached !== null &&
                $input !== null &&
                $cached > $input
            )
        ) {
            throw new AIRequestException(
                'invalid_response',
                $response->status(),
                $metadata
            );
        }

        $metadata['model'] = $remote['model'];
        $metadata['model_source'] = 'provider';

        foreach ($tokenFields as $field) {
            $metadata[$field] = $remote[$field] ?? null;
        }

        $finishReason = $remote['finish_reason'] ?? null;

        $metadata['finish_reason'] =
            is_string($finishReason) &&
            preg_match('/^[A-Z_]{1,50}$/', $finishReason)
                ? $finishReason
                : null;

        $metadata['estimated_cost'] = null;
        $metadata['currency'] = 'IDR';

        if ($metadata['finish_reason'] !== 'STOP') {
            throw new AIRequestException(
                'invalid_response',
                $response->status(),
                $metadata
            );
        }

        return [
            'data' => $data,
            'metadata' => $metadata,
        ];
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round(
            (hrtime(true) - $startedAt) / 1000000
        );
    }
}
