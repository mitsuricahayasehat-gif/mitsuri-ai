<?php

namespace App\Filament\Resources\ContentPlans\Pages;

use App\Filament\Resources\ContentPlans\ContentPlanResource;
use App\Support\ContentPlanValidation;
use Filament\Resources\Pages\CreateRecord;

class CreateContentPlan extends CreateRecord
{
    protected static string $resource = ContentPlanResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = 'draft';

        ContentPlanValidation::validate($data);

        return $data;
    }
}
