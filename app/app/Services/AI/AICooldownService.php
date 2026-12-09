<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

class AICooldownService
{
    public const CACHE_STORE = 'redis';

    public const KEY_PREFIX = 'mitsuri:ai:cooldown:';

    public const LOCK_TTL = 10;

    public const LOCK_WAIT = 3;

    public function activate(
        string $provider,
        string $model,
        int $seconds
    ): int {
        if (
            $seconds < 1
            || $seconds > AIRetryPolicyService::MAX_RETRY_DELAY
        ) {
            throw new InvalidArgumentException(
                'Invalid cooldown duration.'
            );
        }

        $key = $this->key($provider, $model);

        $cache = Cache::store(self::CACHE_STORE);

        return $cache
            ->lock($key.':lock', self::LOCK_TTL)
            ->block(self::LOCK_WAIT, function () use (
                $cache,
                $key,
                $seconds
            ) {
                $now = time();

                $existing = $this->readExpiration($key);

                $expiresAt = max(
                    $existing,
                    $now + $seconds
                );

                $remaining = $expiresAt - $now;

                if (!$cache->put(
                    $key,
                    $expiresAt,
                    $remaining
                )) {
                    throw new RuntimeException(
                        'Unable to persist AI cooldown.'
                    );
                }

                return $remaining;
            });
    }

    public function remainingSeconds(
        string $provider,
        string $model
    ): int {
        $expiresAt = $this->readExpiration(
            $this->key($provider, $model)
        );

        return max(0, $expiresAt - time());
    }

    public function isCoolingDown(
        string $provider,
        string $model
    ): bool {
        return $this->remainingSeconds(
            $provider,
            $model
        ) > 0;
    }

    public function getStatus(
        string $provider,
        string $model
    ): array {
        $provider = strtolower(trim($provider));

        $model = strtolower(trim($model));

        $remaining = $this->remainingSeconds(
            $provider,
            $model
        );

        return [
            'provider' => $provider,
            'model' => $model,
            'cooling_down' => $remaining > 0,
            'remaining_seconds' => $remaining,
        ];
    }

    private function readExpiration(
        string $key
    ): int {
        $value = Cache::store(self::CACHE_STORE)
            ->get($key);

        if ($value === null) {
            return 0;
        }

        if (
            is_string($value)
            && preg_match('/^[1-9][0-9]*$/D', $value)
        ) {
            $value = filter_var(
                $value,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
        }

        if (!is_int($value) || $value < 1) {
            throw new RuntimeException(
                'Invalid AI cooldown cache value.'
            );
        }

        return $value;
    }

    private function key(
        string $provider,
        string $model
    ): string {
        $provider = strtolower(trim($provider));

        $model = strtolower(trim($model));

        if (
            $provider === ''
            || $model === ''
            || strlen($provider) > 50
            || strlen($model) > 150
        ) {
            throw new InvalidArgumentException(
                'Invalid AI provider or model.'
            );
        }

        return self::KEY_PREFIX.hash(
            'sha256',
            $provider."\0".$model
        );
    }
}
