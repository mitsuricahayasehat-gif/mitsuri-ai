<?php

namespace App\Filament\Resources\Contents\Pages;

use App\Filament\Resources\Contents\ContentResource;
use App\Support\ContentValidation;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditContent extends EditRecord
{
    protected static string $resource = ContentResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['status']);

        ContentValidation::validate(array_merge(
            $this->record->only([
                'brand_id',
                'title',
                'slug',
                'content_type',
                'format',
                'target_platforms',
                'planned_date',
            ]),
            $data
        ));

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }
}
