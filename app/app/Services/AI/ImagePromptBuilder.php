<?php

namespace App\Services\AI;

use App\Models\ContentVersion;

class ImagePromptBuilder
{
    public const FORMAT_INSTAGRAM_FEED = 'instagram_feed';

    public const FORMAT_INSTAGRAM_SQUARE = 'instagram_square';

    public const FORMAT_INSTAGRAM_STORY = 'instagram_story';

    /**
     * @return array<string, array{label: string, width: int, height: int, aspect_ratio: string}>
     */
    public static function presets(): array
    {
        return [
            self::FORMAT_INSTAGRAM_FEED => [
                'label' => 'Instagram Feed — 1080 × 1350 px (4:5)',
                'width' => 1080,
                'height' => 1350,
                'aspect_ratio' => '4:5',
            ],
            self::FORMAT_INSTAGRAM_SQUARE => [
                'label' => 'Instagram Square — 1080 × 1080 px (1:1)',
                'width' => 1080,
                'height' => 1080,
                'aspect_ratio' => '1:1',
            ],
            self::FORMAT_INSTAGRAM_STORY => [
                'label' => 'Instagram Story — 1080 × 1920 px (9:16)',
                'width' => 1080,
                'height' => 1920,
                'aspect_ratio' => '9:16',
            ],
        ];
    }

    /**
     * @return array{label: string, width: int, height: int, aspect_ratio: string}
     */
    public static function preset(string $formatPreset): array
    {
        $presets = self::presets();

        return $presets[$formatPreset] ?? $presets[self::FORMAT_INSTAGRAM_FEED];
    }

    public function build(
        ContentVersion $version,
        string $formatPreset = self::FORMAT_INSTAGRAM_FEED,
        ?string $customNotes = null
    ): string {
        $version->loadMissing(['content.brand', 'content.campaign']);

        $content = $version->content;
        $brand = $content?->brand;
        $preset = self::preset($formatPreset);
        $overrides = is_array($version->platform_overrides)
            ? $version->platform_overrides
            : [];

        $platformKey = match ($formatPreset) {
            self::FORMAT_INSTAGRAM_STORY => 'instagram_story',
            default => 'instagram_feed',
        };

        $platformData = is_array($overrides[$platformKey] ?? null)
            ? $overrides[$platformKey]
            : [];

        $visualBrief = trim((string) ($platformData['visual_brief'] ?? $version->visual_brief ?? ''));
        $headline = trim((string) ($platformData['headline'] ?? $version->headline ?? $content?->title ?? ''));
        $caption = trim((string) ($platformData['caption'] ?? $version->caption ?? ''));
        $brandName = trim((string) ($brand?->name ?: 'Mitsuri Family Massage & Reflexology'));
        $primaryColor = trim((string) ($brand?->primary_color ?: '#70263E'));
        $secondaryColor = trim((string) ($brand?->secondary_color ?: '#B58E59'));

        $lines = [
            "Create a high-end editorial social media photograph/visual for {$brandName}.",
            'Business identity: professional, warm, serene, Japanese-inspired family massage and reflexology wellness sanctuary in Gading Serpong, Tangerang.',
            "Format & composition: {$preset['label']} (aspect ratio {$preset['aspect_ratio']}), balanced vertical framing with clean breathing space for optional marketing overlay.",
            "Brand color mood: subtle warm maroon ({$primaryColor}) and muted champagne gold ({$secondaryColor}) accents, warm wood textures, soft natural daylight, calm zen spa ambiance.",
        ];

        if ($headline !== '') {
            $lines[] = "Content theme / headline: {$headline}";
        }

        if ($visualBrief !== '') {
            $lines[] = "Visual brief: {$visualBrief}";
        } elseif ($caption !== '') {
            $snippet = mb_substr(preg_replace('/\s+/', ' ', $caption) ?? $caption, 0, 500);
            $lines[] = "Content context: {$snippet}";
        }

        if (filled($customNotes)) {
            $lines[] = 'Additional creative direction from marketing admin: ' . trim((string) $customNotes);
        }

        $lines[] = 'Strict brand safety rules: strictly family-friendly and modest, zero vulgar or suggestive elements, no medical or disease-curing visuals, do not invent prices or discount badges, do not render garbled text or fake logos/watermarks, photorealistic editorial quality.';

        return implode("\n\n", $lines);
    }
}
