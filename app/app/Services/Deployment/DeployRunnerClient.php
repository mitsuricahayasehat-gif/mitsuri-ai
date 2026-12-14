<?php

namespace App\Services\Deployment;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DeployRunnerClient
{
    public function isConfigured(): bool
    {
        $url = trim((string) config('services.deploy_runner.url', ''));
        $secret = trim((string) config('services.deploy_runner.secret', ''));

        return $url !== '' && strlen($secret) >= 32;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(bool $fetch = false): array
    {
        $target = $fetch ? '/status?fetch=1' : '/status';

        return $this->request('GET', $target);
    }

    /**
     * @return array<string, mixed>
     */
    public function triggerDeploy(bool $runMigrations, string $requestedBy): array
    {
        return $this->request('POST', '/deploy', [
            'run_migrations' => $runMigrations,
            'requested_by' => mb_substr(trim($requestedBy), 0, 120) ?: 'admin',
        ]);
    }

    public function buildSignature(
        string $secret,
        int $timestamp,
        string $method,
        string $requestTarget,
        string $rawBody
    ): string {
        $bodyHash = hash('sha256', $rawBody);
        $canonical = implode("\n", [
            (string) $timestamp,
            strtoupper($method),
            $requestTarget,
            $bodyHash,
        ]);

        return hash_hmac('sha256', $canonical, $secret);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $requestTarget, ?array $payload = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException(
                'Deploy runner belum dikonfigurasi. Lengkapi DEPLOY_RUNNER_URL dan DEPLOY_RUNNER_SECRET (minimal 32 karakter) di .env.'
            );
        }

        $baseUrl = rtrim(trim((string) config('services.deploy_runner.url')), '/');
        $secret = trim((string) config('services.deploy_runner.secret'));
        $timeout = max(5, min(60, (int) config('services.deploy_runner.timeout', 15)));

        $rawBody = $payload !== null
            ? json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : '';

        $timestamp = time();
        $signature = $this->buildSignature($secret, $timestamp, $method, $requestTarget, $rawBody);

        $url = $baseUrl . $requestTarget;

        try {
            $pending = Http::connectTimeout(5)
                ->timeout($timeout)
                ->acceptJson()
                ->withHeaders([
                    'X-Deploy-Timestamp' => (string) $timestamp,
                    'X-Deploy-Signature' => $signature,
                ]);

            if (strtoupper($method) === 'POST') {
                $response = $pending->withBody($rawBody, 'application/json')->post($url);
            } else {
                $response = $pending->get($url);
            }
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Tidak dapat terhubung ke layanan Deploy Runner di server Ubuntu. Pastikan service mitsuri-deploy-runner aktif.',
                0,
                $exception
            );
        }

        $decoded = $response->json();
        $data = is_array($decoded) ? $decoded : [];

        if (! $response->successful()) {
            $message = is_string($data['message'] ?? null) && $data['message'] !== ''
                ? $data['message']
                : 'Deploy runner mengembalikan error HTTP ' . $response->status() . '.';

            throw new RuntimeException($message, $response->status());
        }

        return $data;
    }
}
