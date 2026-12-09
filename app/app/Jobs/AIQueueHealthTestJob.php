<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AIQueueHealthTestJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public bool $failOnTimeout = true;

    public function __construct(
        public string $testId
    ) {
        $this->onConnection('redis-ai');
        $this->onQueue('ai-generation');
    }

    public function handle(): void
    {
        $result = [
            'test_id' => $this->testId,
            'status' => 'success',
            'connection' => $this->job->getConnectionName(),
            'queue' => $this->job->getQueue(),
            'attempt' => $this->attempts(),
            'hostname' => gethostname(),
            'timeout' => $this->timeout,
            'timestamp' => now()->toIso8601String(),
        ];

        Log::info('MITSURI AI QUEUE TEST SUCCESS', $result);

        Cache::store('redis')->put(
            'ai_queue_health_test:' . $this->testId,
            $result,
            600
        );
    }
}
