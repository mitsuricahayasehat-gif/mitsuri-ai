<?php

namespace App\Services\AI;

use App\Models\Content;
use App\Models\ContentVersion;
use App\Exceptions\AI\AIRequestException;
use App\Services\ContentVersionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class AIContentGeneratorService
{
    public function generate(Content $content): ContentVersion
    {
        $content->refresh();

        $startedAt = hrtime(true);

        $logService = app(
            AIGenerationLogService::class
        );

        $log = $logService->start(
            $content,
            N8nContentClient::PROVIDER,
            N8nContentClient::MODEL,
            N8nContentClient::WORKFLOW_VERSION
        );

        $metadata = [];

        $httpStatus = null;

        $stage = 'content_status';

        try {

            if (in_array(
                $content->status,
                ['approved', 'scheduled', 'published'],
                true
            )) {
                throw ValidationException::withMessages([
                    'content' =>
                        'Konten dengan status ini tidak dapat direvisi.'
                ]);
            }

            $stage = 'request';

            $response = app(
                N8nContentClient::class
            )->generateWithMetadata(
                $content,
                $log->request_id
            );

            $result = $response['data'];

            $metadata = $response['metadata'];

            $httpStatus =
                $metadata['http_status'] ?? null;

            $stage = 'validation';

            $validationStartedAt = hrtime(true);

            $validated = app(
                AIContentOutputValidator::class
            )->validate($content, $result);

            $metadata['validation_status'] = 'passed';

            $metadata['validation_duration_ms'] =
                $this->elapsedMs($validationStartedAt);

            $metadata['generated_platforms'] =
                array_keys($validated['platform_overrides']);

            $metadata['platform_count'] =
                count($validated['platform_overrides']);

            $metadata['has_reels_script'] =
                !empty(
                    $validated['platform_overrides']
                    ['instagram_reels']['script']
                );

            $metadata['hashtag_count'] =
                count($validated['hashtags']);

            $metadata['generation_duration_ms'] =
                $this->elapsedMs($startedAt);

            $metadata['generated_at'] =
                now()->toIso8601String();

            $stage = 'persistence';

            return DB::transaction(function () use (
                $content,
                $validated,
                $metadata,
                $log,
                $logService,
                $startedAt
            ) {

                $version = app(
                    ContentVersionService::class
                )->create($content, [
                    'source' => 'ai',
                    'headline' => $validated['headline'],
                    'caption' => $validated['caption'],
                    'script' => $validated['script'] ?? null,
                    'visual_brief' => $validated['visual_brief'],
                    'call_to_action' => $validated['call_to_action'],
                    'hashtags' => $validated['hashtags'],
                    'platform_overrides' =>
                        $validated['platform_overrides'],
                    'ai_metadata' => $metadata,
                    'language' => $validated['language'],
                ]);

                $logService->succeed(
                    $log,
                    $version,
                    $metadata,
                    $this->elapsedMs($startedAt)
                );

                return $version;
            });

        } catch (Throwable $e) {

            $errorType = 'unexpected_error';

            if ($e instanceof AIRequestException) {

                $errorType = $e->errorType;

                $httpStatus = $e->httpStatus;

                $metadata = array_replace(
                    $metadata,
                    $e->metadata
                );

            } elseif ($e instanceof ValidationException) {

                if (
                    $stage === 'content_status' ||
                    (
                        $stage === 'persistence' &&
                        array_key_exists('content', $e->errors())
                    )
                ) {

                    $errorType = 'content_locked';

                } elseif ($stage === 'validation') {

                    $errorType = 'validation_error';

                    $metadata['validation_status'] = 'failed';

                    $metadata['validation_duration_ms'] =
                        $this->elapsedMs($validationStartedAt);

                } elseif ($stage === 'persistence') {

                    $errorType = 'database_error';
                }

            } elseif ($stage === 'persistence') {

                $errorType = 'database_error';
            }

            $metadata['generation_duration_ms'] =
                $this->elapsedMs($startedAt);

            try {

                $logService->fail(
                    $log,
                    $errorType,
                    $this->elapsedMs($startedAt),
                    $httpStatus,
                    $metadata
                );

            } catch (Throwable $loggingError) {

                Log::error(
                    'AI generation log finalization failed.',
                    [
                        'request_id' => $log->request_id,
                        'error_type' => $errorType,
                    ]
                );
            }

            throw $e;
        }
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round(
            (hrtime(true) - $startedAt) / 1000000
        );
    }
}
