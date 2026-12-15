<?php

namespace App\Services\AI\Contracts;

interface ImageGeneratorInterface
{
    public function provider(): string;

    /**
     * Generate raw image binary and normalized metadata.
     *
     * @param  array<string, mixed>  $context
     * @return array{
     *     image_binary: string,
     *     source_mime_type: string,
     *     revised_note: ?string,
     *     metadata: array<string, mixed>
     * }
     */
    public function generate(
        string $prompt,
        string $model,
        string $aspectRatio,
        string $requestId,
        array $context = []
    ): array;
}
