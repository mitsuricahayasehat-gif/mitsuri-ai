<?php

namespace App\Filament\Resources\Contents\Pages;

use App\Filament\Resources\Contents\ContentResource;
use App\Jobs\ProcessAIGenerationJob;
use App\Services\AI\AIGenerationJobService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ViewContent extends ViewRecord
{
    protected static string $resource = ContentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateWithAi')
                ->label('Generate with AI')
                ->icon('heroicon-o-sparkles')
                ->color('info')
                ->requiresConfirmation()
                ->modalHeading('Generate konten dengan AI?')
                ->modalDescription('AI akan membuat versi konten baru. Hasilnya tetap berstatus draft dan perlu diperiksa sebelum digunakan.')
                ->modalSubmitActionLabel('Ya, Generate')
                ->visible(fn (): bool => in_array(
                    $this->record->status,
                    ['draft', 'rejected'],
                    true,
                ))
                ->disabled(fn (): bool => $this->record
                    ->aiGenerationJobs()
                    ->active()
                    ->exists())
                ->action(function (AIGenerationJobService $jobs): void {
                    $content = $this->record;

                    try {
                        DB::transaction(function () use ($jobs, $content): void {
                            $job = $jobs->createJob(
                                (int) $content->getKey(),
                                auth()->id(),
                            );

                            ProcessAIGenerationJob::dispatch((int) $job->getKey());
                        }, 3);

                        Notification::make()
                            ->title('AI generation masuk antrean')
                            ->body('Proses berjalan di background. Hasilnya akan tersimpan sebagai Content Version untuk direview.')
                            ->success()
                            ->send();
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->title('AI generation tidak dapat dijalankan')
                            ->body('Periksa status konten atau pastikan tidak ada proses AI lain yang masih aktif.')
                            ->warning()
                            ->send();
                    }
                }),

            EditAction::make(),
        ];
    }
}
