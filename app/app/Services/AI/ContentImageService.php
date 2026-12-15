<?php

namespace App\Services\AI;

use App\Jobs\GenerateContentImageJob;
use App\Models\ContentImage;
use App\Models\ContentVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContentImageService
{
    public function __construct(
        private readonly ImageGeneratorManager $manager,
        private readonly ImagePromptBuilder $promptBuilder
    ) {}

    /**
     * @param  array{
     *     provider?: ?string,
     *     model?: ?string,
     *     format_preset?: ?string,
     *     prompt?: ?string,
     *     custom_notes?: ?string
     * }  $options
     */
    public function queueGeneration(
        ContentVersion $version,
        array $options = [],
        ?int $userId = null
    ): ContentImage {
        $provider = strtolower(trim((string) ($options['provider'] ?? $this->manager->defaultProvider())));

        if (! $this->manager->isProviderEnabled($provider)) {
            throw ValidationException::withMessages([
                'provider' => "Provider '{$provider}' belum diaktifkan.",
            ]);
        }

        $model = trim((string) ($options['model'] ?? ''));
        if ($model === '') {
            $model = $this->manager->defaultModel($provider);
        }

        if (preg_match('/\A[a-zA-Z0-9._-]{3,100}\z/', $model) !== 1) {
            throw ValidationException::withMessages([
                'model' => 'Format nama model AI tidak valid.',
            ]);
        }

        $formatPreset = (string) ($options['format_preset'] ?? ImagePromptBuilder::FORMAT_INSTAGRAM_FEED);
        $preset = ImagePromptBuilder::preset($formatPreset);

        $prompt = trim((string) ($options['prompt'] ?? ''));
        if ($prompt === '') {
            $prompt = $this->promptBuilder->build(
                $version,
                $formatPreset,
                $options['custom_notes'] ?? null
            );
        }

        if (mb_strlen($prompt) > 8000) {
            throw ValidationException::withMessages([
                'prompt' => 'Prompt gambar terlalu panjang (maksimal 8000 karakter).',
            ]);
        }

        $requestId = (string) Str::uuid();

        return DB::transaction(function () use (
            $version,
            $provider,
            $model,
            $formatPreset,
            $preset,
            $prompt,
            $requestId,
            $userId,
            $options
        ): ContentImage {
            $lockedVersion = ContentVersion::query()
                ->whereKey($version->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedVersion->images()->active()->exists()) {
                throw ValidationException::withMessages([
                    'image' => 'Masih ada proses generasi gambar yang sedang berjalan untuk versi konten ini.',
                ]);
            }

            $image = $lockedVersion->images()->create([
                'provider' => $provider,
                'model' => $model,
                'prompt' => $prompt,
                'disk' => 'public',
                'path' => '',
                'width' => null,
                'height' => null,
                'mime_type' => null,
                'file_size' => null,
                'status' => ContentImage::STATUS_PENDING,
                'is_selected' => false,
                'metadata' => [
                    'request_id' => $requestId,
                    'format_preset' => $formatPreset,
                    'format_label' => $preset['label'],
                    'aspect_ratio' => $preset['aspect_ratio'],
                    'target_width' => $preset['width'],
                    'target_height' => $preset['height'],
                    'output_format' => 'image/jpeg',
                    'jpeg_quality' => ContentImageStorageService::JPEG_QUALITY,
                    'custom_notes' => filled($options['custom_notes'] ?? null)
                        ? trim((string) $options['custom_notes'])
                        : null,
                    'requested_by' => $userId,
                    'requested_at' => now()->toIso8601String(),
                ],
            ]);

            GenerateContentImageJob::dispatch((int) $image->getKey());

            return $image;
        }, 3);
    }

    public function selectPrimary(ContentImage $image): ContentImage
    {
        return DB::transaction(function () use ($image): ContentImage {
            $lockedVersion = ContentVersion::query()
                ->whereKey($image->content_version_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedImage = ContentImage::query()
                ->where('content_version_id', $lockedVersion->getKey())
                ->whereKey($image->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! in_array($lockedImage->status, [
                    ContentImage::STATUS_READY,
                    ContentImage::STATUS_APPROVED,
                ], true)
                || ! $lockedImage->hasFile()
            ) {
                throw ValidationException::withMessages([
                    'image' => 'Hanya gambar berstatus Ready atau Approved yang dapat dipilih sebagai gambar utama.',
                ]);
            }

            $lockedVersion->images()
                ->whereKeyNot($lockedImage->getKey())
                ->where('is_selected', true)
                ->update(['is_selected' => false]);

            $lockedImage->update(['is_selected' => true]);

            return $lockedImage->fresh();
        }, 3);
    }

    public function approve(ContentImage $image, int $adminUserId): ContentImage
    {
        return DB::transaction(function () use ($image, $adminUserId): ContentImage {
            $lockedVersion = ContentVersion::query()
                ->whereKey($image->content_version_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedImage = ContentImage::query()
                ->where('content_version_id', $lockedVersion->getKey())
                ->whereKey($image->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! in_array($lockedImage->status, [
                    ContentImage::STATUS_READY,
                    ContentImage::STATUS_REJECTED,
                ], true)
                || ! $lockedImage->hasFile()
            ) {
                throw ValidationException::withMessages([
                    'image' => 'Gambar ini belum siap atau sudah disetujui.',
                ]);
            }

            $metadata = $lockedImage->metadata ?? [];
            $metadata['approval'] = [
                'status' => 'approved',
                'approved_by' => $adminUserId,
                'approved_at' => now()->toIso8601String(),
                'rejection_reason' => null,
            ];

            $hasSelectedAlready = $lockedVersion->images()
                ->where('is_selected', true)
                ->exists();

            $lockedImage->update([
                'status' => ContentImage::STATUS_APPROVED,
                'is_selected' => $hasSelectedAlready ? $lockedImage->is_selected : true,
                'metadata' => $metadata,
            ]);

            return $lockedImage->fresh();
        }, 3);
    }

    public function reject(ContentImage $image, int $adminUserId, string $reason): ContentImage
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Alasan penolakan minimal 5 karakter.',
            ]);
        }

        return DB::transaction(function () use ($image, $adminUserId, $cleanReason): ContentImage {
            $lockedVersion = ContentVersion::query()
                ->whereKey($image->content_version_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedImage = ContentImage::query()
                ->where('content_version_id', $lockedVersion->getKey())
                ->whereKey($image->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! in_array($lockedImage->status, [
                    ContentImage::STATUS_READY,
                    ContentImage::STATUS_APPROVED,
                ], true)
            ) {
                throw ValidationException::withMessages([
                    'image' => 'Status gambar ini tidak dapat ditolak.',
                ]);
            }

            $metadata = $lockedImage->metadata ?? [];
            $metadata['approval'] = [
                'status' => 'rejected',
                'rejected_by' => $adminUserId,
                'rejected_at' => now()->toIso8601String(),
                'rejection_reason' => mb_substr($cleanReason, 0, 2000),
            ];

            $lockedImage->update([
                'status' => ContentImage::STATUS_REJECTED,
                'is_selected' => false,
                'metadata' => $metadata,
            ]);

            return $lockedImage->fresh();
        }, 3);
    }
}
