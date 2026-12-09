<?php

namespace App\Filament\Resources\ContentVersions\Pages;

use App\Filament\Resources\ContentVersions\ContentVersionResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditContentVersion extends EditRecord
{
    protected static string $resource = ContentVersionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
