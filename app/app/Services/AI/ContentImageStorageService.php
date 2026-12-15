<?php

namespace App\Services\AI;

use App\Models\ContentVersion;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ContentImageStorageService
{
    public const MAX_RAW_BYTES = 15 * 1024 * 1024; // 15 MB

    public const JPEG_QUALITY = 92;

    private const ALLOWED_MIMES = [
        'image/png',
        'image/jpeg',
        'image/webp',
    ];

    /**
     * Validate raw image bytes via Fileinfo, normalize via PHP GD to exact target
     * dimensions (center-cropped, aspect-preserving), encode as JPEG 92, and store
     * permanently on the public disk.
     *
     * @return array{
     *     disk: string,
     *     path: string,
     *     width: int,
     *     height: int,
     *     mime_type: string,
     *     file_size: int,
     *     source_width: int,
     *     source_height: int,
     *     source_mime_type: string
     * }
     */
    public function processAndStore(
        ContentVersion $version,
        string $rawBinary,
        int $targetWidth = 1080,
        int $targetHeight = 1350,
        string $disk = 'public'
    ): array {
        $rawSize = strlen($rawBinary);
        if ($rawSize === 0 || $rawSize > self::MAX_RAW_BYTES) {
            throw new RuntimeException('Ukuran payload gambar tidak valid atau melebihi batas 15 MB.');
        }

        if (! extension_loaded('fileinfo') || ! extension_loaded('gd')) {
            throw new RuntimeException('Ekstensi PHP fileinfo atau GD tidak tersedia di server.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($rawBinary);

        if (! in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            throw new RuntimeException("Format gambar tidak didukung ({$detectedMime}).");
        }

        $source = @imagecreatefromstring($rawBinary);
        if ($source === false) {
            throw new RuntimeException('Gagal membaca data gambar dengan PHP GD.');
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        if ($sourceWidth < 64 || $sourceHeight < 64) {
            imagedestroy($source);
            throw new RuntimeException('Dimensi gambar dari AI terlalu kecil.');
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($canvas === false) {
            imagedestroy($source);
            throw new RuntimeException('Gagal menyiapkan kanvas gambar target.');
        }

        // Fill white background before resampling so PNG/WebP transparency renders cleanly in JPEG.
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);

        // Compute aspect-preserving center crop rectangle on source image.
        $sourceRatio = $sourceWidth / $sourceHeight;
        $targetRatio = $targetWidth / $targetHeight;

        if ($sourceRatio > $targetRatio) {
            // Source is wider than target -> crop left/right equally.
            $cropHeight = $sourceHeight;
            $cropWidth = (int) round($sourceHeight * $targetRatio);
            $srcX = (int) floor(($sourceWidth - $cropWidth) / 2);
            $srcY = 0;
        } else {
            // Source is taller (or equal) -> crop top/bottom equally.
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $targetRatio);
            $srcX = 0;
            $srcY = (int) floor(($sourceHeight - $cropHeight) / 2);
        }

        $resampled = imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            max(0, $srcX),
            max(0, $srcY),
            $targetWidth,
            $targetHeight,
            max(1, $cropWidth),
            max(1, $cropHeight)
        );

        imagedestroy($source);

        if (! $resampled) {
            imagedestroy($canvas);
            throw new RuntimeException('Gagal mengubah ukuran gambar ke dimensi target.');
        }

        imageinterlace($canvas, true);

        ob_start();
        $encoded = imagejpeg($canvas, null, self::JPEG_QUALITY);
        $jpegBytes = ob_get_clean();

        imagedestroy($canvas);

        if (! $encoded || ! is_string($jpegBytes) || $jpegBytes === '') {
            throw new RuntimeException('Gagal mengenkode gambar akhir ke format JPEG.');
        }

        $now = now('Asia/Jakarta');
        $relativePath = sprintf(
            'content-images/%s/%s/content-%d/v%d/%s.jpg',
            $now->format('Y'),
            $now->format('m'),
            (int) $version->content_id,
            (int) $version->version_number,
            (string) Str::uuid()
        );

        $stored = Storage::disk($disk)->put($relativePath, $jpegBytes);
        if (! $stored) {
            throw new RuntimeException('Gagal menyimpan file gambar ke storage server.');
        }

        return [
            'disk' => $disk,
            'path' => $relativePath,
            'width' => $targetWidth,
            'height' => $targetHeight,
            'mime_type' => 'image/jpeg',
            'file_size' => strlen($jpegBytes),
            'source_width' => $sourceWidth,
            'source_height' => $sourceHeight,
            'source_mime_type' => $detectedMime,
        ];
    }
}
