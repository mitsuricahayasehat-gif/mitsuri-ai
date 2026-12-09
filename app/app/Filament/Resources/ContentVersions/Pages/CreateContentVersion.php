<?php

namespace App\Filament\Resources\ContentVersions\Pages;

use App\Filament\Resources\ContentVersions\ContentVersionResource;
use App\Models\Content;
use App\Models\ContentVersion;
use App\Services\ContentVersionService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateContentVersion extends CreateRecord
{
    protected static string $resource = ContentVersionResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $content = Content::query()->findOrFail($data['content_id']);

        return app(ContentVersionService::class)->create(
            $content,
            [
                'source' => $data['source'] ?? 'manual',
                'headline' => $data['headline'] ?? null,
                'caption' => $data['caption'] ?? null,
                'script' => $data['script'] ?? null,
                'visual_brief' => $data['visual_brief'] ?? null,
                'call_to_action' => $data['call_to_action'] ?? null,
                'language' => $data['language'] ?? 'id',
            ]
        );
    }
}
