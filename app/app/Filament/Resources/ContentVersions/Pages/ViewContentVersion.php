<?php

namespace App\Filament\Resources\ContentVersions\Pages;

use App\Filament\Resources\ContentVersions\ContentVersionResource;
use Filament\Resources\Pages\ViewRecord;

class ViewContentVersion extends ViewRecord
{
    protected static string $resource = ContentVersionResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
