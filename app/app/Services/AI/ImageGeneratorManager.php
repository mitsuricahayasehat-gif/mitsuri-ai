<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\ImageGeneratorInterface;
use RuntimeException;

class ImageGeneratorManager
{
    public function driver(?string $provider = null): ImageGeneratorInterface
    {
        $resolved = strtolower(trim($provider ?: $this->defaultProvider()));

        return match ($resolved) {
            'google' => app(N8nGeminiImageClient::class),
            'openai' => throw new RuntimeException(
                'Provider ChatGPT / OpenAI Image Generation belum diaktifkan (dijadwalkan pada tahap selanjutnya).'
            ),
            default => throw new RuntimeException(
                "Provider AI Image '{$resolved}' tidak didukung."
            ),
        };
    }

    public function defaultProvider(): string
    {
        return (string) config('services.ai_image.default_provider', 'google');
    }

    public function defaultModel(?string $provider = null): string
    {
        $resolved = strtolower(trim($provider ?: $this->defaultProvider()));

        return (string) config(
            "services.ai_image.providers.{$resolved}.default_model",
            config('services.ai_image.default_model', 'gemini-2.5-flash-image')
        );
    }

    /**
     * @return array<string, string>
     */
    public function enabledProviderOptions(): array
    {
        $providers = config('services.ai_image.providers', []);
        $options = [];

        foreach ($providers as $key => $meta) {
            if (! empty($meta['enabled'])) {
                $options[$key] = (string) ($meta['label'] ?? $key);
            }
        }

        return $options ?: ['google' => 'Google Gemini (via n8n)'];
    }

    /**
     * @return array<string, string>
     */
    public function modelOptions(?string $provider = null): array
    {
        $resolved = strtolower(trim($provider ?: $this->defaultProvider()));
        $models = config("services.ai_image.providers.{$resolved}.models", []);

        return is_array($models) ? $models : [];
    }

    public function isProviderEnabled(string $provider): bool
    {
        $resolved = strtolower(trim($provider));

        return (bool) config("services.ai_image.providers.{$resolved}.enabled", false);
    }
}
