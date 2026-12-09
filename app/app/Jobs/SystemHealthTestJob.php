<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SystemHealthTestJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        //
    }

    public function handle(): void
    {
        Log::info('MITSURI QUEUE TEST SUCCESS', [
            'project' => 'Mitsuri AI Agent',
            'status' => 'success',
            'queue' => 'default',
            'timestamp' => now()->toDateTimeString(),
            'hostname' => gethostname(),
        ]);
    }
}
