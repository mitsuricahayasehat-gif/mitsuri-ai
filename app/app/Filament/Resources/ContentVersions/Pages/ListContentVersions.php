<?php

namespace App\Filament\Resources\ContentVersions\Pages;

use App\Filament\Resources\ContentVersions\ContentVersionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListContentVersions extends ListRecords
{
    protected static string $resource = ContentVersionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
