<?php

namespace App\Services\AI;

use App\Exceptions\AI\AIRequestException;
use App\Services\AI\Contracts\ImageGeneratorInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class N8nGeminiImageClient implements ImageGeneratorInterface
{
    public const PROVIDER = 'google';

    public const WORKFLOW_VERSION = 'image-v1';

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function generate(
        string $prompt,
        string $model,
        string $aspectRatio,
        string $requestId,
        array $context = []
    ): array {
        if (! Str::isUuid($requestId)) {
            throw new RuntimeException('Invalid AI image request ID.');
        }

        $webhookUrl = trim((string) config(
            'services.ai_image.providers.google.webhook_url',
            'http://n8n:5678/webhook/mitsuri-ai/generate-image-v1'
        ));
        $timeout = max(15, min(240, (int) config('services.ai_image.timeout', 120)));

        $startedAt = hrtime(true);
        $requestedAt = now()->toIso8601String();

        $metadata = [
            'schema_version' => '1.0',
            'request_id' => $requestId,
            'provider' => self::PROVIDER,
            'model' => $model,
            'model_source' => 'configured',
            'workflow_version' => self::WORKFLOW_VERSION,
            'aspect_ratio' => $aspectRatio,
            'http_status' => null,
            'duration_ms' => null,
            'requested_at' => $requestedAt,
            'completed_at' => null,
            'input_tokens' => null,
            'output_tokens' => null,
            'total_tokens' => null,
            'finish_reason' => null,
        ];

        try {
            $response = Http::connectTimeout(10)
                ->timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->withHeaders([
                    'X-Request-ID' => $requestId,
                ])
                ->post($webhookUrl, [
                    'request_id' => $requestId,
                    'provider' => self::PROVIDER,
                    'model' => $model,
                    'aspect_ratio' => $aspectRatio,
                    'prompt' => $prompt,
                    'context' => $context,
                ]);
        } catch (ConnectionException $exception) {
            $metadata['duration_ms'] = $this->elapsedMs($startedAt);
            $metadata['completed_at'] = now()->toIso8601String();

            $message = strtolower($exception->getMessage());
            $isTimeout = str_contains($message, 'curl error 28')
                || str_contains($message, 'timed out')
                || str_contains($message, 'timeout');

            throw new AIRequestException(
                $isTimeout ? 'timeout' : 'connection_error',
                null,
                $metadata,
                $exception
            );
        }

        $metadata['http_status'] = $response->status();
        $metadata['duration_ms'] = $this->elapsedMs($startedAt);
        $metadata['completed_at'] = now()->toIso8601String();

        if (! $response->successful()) {
            $decodedError = json_decode($response->body(), true, 512);
            $providerEvidence = is_array($decodedError['provider_evidence'] ?? null)
                ? $decodedError['provider_evidence']
                : null;

            throw AIRequestException::fromHttpStatus(
                $response->status(),
                $metadata,
                $providerEvidence
            );
        }

        try {
            $result = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new AIRequestException('invalid_response', $response->status(), $metadata, $exception);
        }

        if (! is_array($result) || array_is_list($result)) {
            throw new AIRequestException('invalid_response', $response->status(), $metadata);
        }

        $data = $result['data'] ?? null;
        $remote = $result['metadata'] ?? null;

        if (
            ! is_array($data)
            || array_is_list($data)
            || ! is_array($remote)
            || array_is_list($remote)
        ) {
            throw new AIRequestException('invalid_response', $response->status(), $metadata);
        }

        if (
            ($remote['schema_version'] ?? null) !== '1.0'
            || ($remote['request_id'] ?? null) !== $requestId
            || ($remote['provider'] ?? null) !== self::PROVIDER
            || ($remote['workflow_version'] ?? null) !== self::WORKFLOW_VERSION
            || ($remote['finish_reason'] ?? null) !== 'STOP'
        ) {
            throw new AIRequestException('invalid_response', $response->status(), $metadata);
        }

        $base64 = $data['image_base64'] ?? null;
        if (! is_string($base64) || trim($base64) === '') {
            throw new AIRequestException('invalid_response', $response->status(), $metadata);
        }

        $binary = base64_decode($base64, true);
        if ($binary === false || $binary === '') {
            throw new AIRequestException('invalid_response', $response->status(), $metadata);
        }

        $sourceMime = is_string($data['mime_type'] ?? null) && $data['mime_type'] !== ''
            ? $data['mime_type']
            : 'image/png';

        $remoteModel = is_string($remote['model'] ?? null) && trim($remote['model']) !== ''
            ? trim($remote['model'])
            : $model;

        $metadata['model'] = $remoteModel;
        $metadata['model_source'] = ($remote['model_source'] ?? null) === 'provider' ? 'provider' : 'configured';
        $metadata['input_tokens'] = is_int($remote['input_tokens'] ?? null) ? $remote['input_tokens'] : null;
        $metadata['output_tokens'] = is_int($remote['output_tokens'] ?? null) ? $remote['output_tokens'] : null;
        $metadata['total_tokens'] = is_int($remote['total_tokens'] ?? null) ? $remote['total_tokens'] : null;
        $metadata['finish_reason'] = 'STOP';

        $revisedNote = is_string($data['revised_note'] ?? null) && trim($data['revised_note']) !== ''
            ? mb_substr(trim($data['revised_note']), 0, 1000)
            : null;

        return [
            'image_binary' => $binary,
            'source_mime_type' => $sourceMime,
            'revised_note' => $revisedNote,
            'metadata' => $metadata,
        ];
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1000000);
    }
}
