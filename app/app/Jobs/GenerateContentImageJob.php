<?php

namespace App\Jobs;

use App\Exceptions\AI\AIRequestException;
use App\Models\ContentImage;
use App\Services\AI\ContentImageStorageService;
use App\Services\AI\ImageGeneratorManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class GenerateContentImageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $contentImageId
    ) {
        $this->onConnection('redis-ai');
        $this->onQueue('ai-generation');
    }

    public function handle(
        ImageGeneratorManager $manager,
        ContentImageStorageService $storage
    ): void {
        $image = $this->claimPendingImage();

        if (! $image) {
            return;
        }

        $startedAt = hrtime(true);
        $metadata = is_array($image->metadata) ? $image->metadata : [];

        try {
            $image->loadMissing('contentVersion.content');
            $version = $image->contentVersion;

            if (! $version) {
                throw new \RuntimeException('ContentVersion tidak ditemukan.');
            }

            $requestId = is_string($metadata['request_id'] ?? null) && Str::isUuid($metadata['request_id'])
                ? $metadata['request_id']
                : (string) Str::uuid();

            $aspectRatio = (string) ($metadata['aspect_ratio'] ?? '4:5');
            $targetWidth = max(256, (int) ($metadata['target_width'] ?? 1080));
            $targetHeight = max(256, (int) ($metadata['target_height'] ?? 1350));

            $driver = $manager->driver($image->provider);

            $generated = $driver->generate(
                $image->prompt,
                $image->model,
                $aspectRatio,
                $requestId,
                [
                    'content_id' => $version->content_id,
                    'content_version_id' => $version->id,
                    'version_number' => $version->version_number,
                    'format_preset' => $metadata['format_preset'] ?? 'instagram_feed',
                ]
            );

            $stored = $storage->processAndStore(
                $version,
                $generated['image_binary'],
                $targetWidth,
                $targetHeight,
                $image->disk ?: 'public'
            );

            $providerMeta = is_array($generated['metadata'] ?? null) ? $generated['metadata'] : [];

            $finalMetadata = array_replace($metadata, [
                'request_id' => $requestId,
                'workflow_version' => $providerMeta['workflow_version'] ?? null,
                'model_source' => $providerMeta['model_source'] ?? 'configured',
                'input_tokens' => $providerMeta['input_tokens'] ?? null,
                'output_tokens' => $providerMeta['output_tokens'] ?? null,
                'total_tokens' => $providerMeta['total_tokens'] ?? null,
                'finish_reason' => $providerMeta['finish_reason'] ?? null,
                'http_status' => $providerMeta['http_status'] ?? 200,
                'provider_duration_ms' => $providerMeta['duration_ms'] ?? null,
                'total_duration_ms' => $this->elapsedMs($startedAt),
                'revised_note' => $generated['revised_note'] ?? null,
                'source_width' => $stored['source_width'],
                'source_height' => $stored['source_height'],
                'source_mime_type' => $stored['source_mime_type'],
                'completed_at' => now()->toIso8601String(),
                'error' => null,
            ]);

            $image->update([
                'model' => (string) ($providerMeta['model'] ?? $image->model),
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'width' => $stored['width'],
                'height' => $stored['height'],
                'mime_type' => $stored['mime_type'],
                'file_size' => $stored['file_size'],
                'status' => ContentImage::STATUS_READY,
                'metadata' => $finalMetadata,
            ]);
        } catch (Throwable $error) {
            $errorType = $error instanceof AIRequestException
                ? $error->errorType
                : 'image_generation_error';

            $httpStatus = $error instanceof AIRequestException
                ? $error->httpStatus
                : null;

            $safeMessage = mb_substr($error->getMessage() ?: 'Gagal menghasilkan gambar AI.', 0, 300);

            $failedMetadata = array_replace($metadata, [
                'total_duration_ms' => $this->elapsedMs($startedAt),
                'failed_at' => now()->toIso8601String(),
                'error' => [
                    'type' => $errorType,
                    'http_status' => $httpStatus,
                    'message' => $safeMessage,
                ],
            ]);

            $image->update([
                'status' => ContentImage::STATUS_FAILED,
                'metadata' => $failedMetadata,
            ]);

            Log::warning('AI image generation job failed.', [
                'content_image_id' => $image->id,
                'content_version_id' => $image->content_version_id,
                'provider' => $image->provider,
                'model' => $image->model,
                'error_type' => $errorType,
                'http_status' => $httpStatus,
            ]);
        }
    }

    private function claimPendingImage(): ?ContentImage
    {
        return DB::transaction(function (): ?ContentImage {
            $image = ContentImage::query()
                ->whereKey($this->contentImageId)
                ->lockForUpdate()
                ->first();

            if (! $image || $image->status !== ContentImage::STATUS_PENDING) {
                return null;
            }

            $metadata = is_array($image->metadata) ? $image->metadata : [];
            $metadata['processing_started_at'] = now()->toIso8601String();

            $image->update([
                'status' => ContentImage::STATUS_PROCESSING,
                'metadata' => $metadata,
            ]);

            return $image;
        }, 3);
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1000000);
    }
}
