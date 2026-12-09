<?php

namespace App\Filament\Resources\Contents\Pages;

use App\Filament\Resources\Contents\ContentResource;
use App\Support\ContentValidation;
use Filament\Resources\Pages\CreateRecord;
use Carbon\CarbonImmutable;

class CreateContent extends CreateRecord
{
    protected static string $resource = ContentResource::class;

    public function mount(): void
    {
        parent::mount();

        $date = request()->query('planned_date');

        if (! is_string($date)) {
            return;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        } catch (\Throwable $e) {
            return;
        }

        if (! $parsed || $parsed->format('Y-m-d') !== $date) {
            return;
        }

        $this->form->fill([
            'planned_date' => $date,
        ]);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = 'draft';

        ContentValidation::validate($data);

        return $data;
    }
}
