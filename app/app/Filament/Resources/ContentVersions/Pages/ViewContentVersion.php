<?php

namespace App\Filament\Resources\ContentVersions\Pages;

use App\Filament\Resources\ContentVersions\ContentVersionResource;
use App\Models\ContentVersion;
use App\Services\AI\ContentImageService;
use App\Services\AI\ImageGeneratorManager;
use App\Services\AI\ImagePromptBuilder;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewContentVersion extends ViewRecord
{
    protected static string $resource = ContentVersionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateImage')
                ->label('Generate Image (IG Feed 4:5)')
                ->icon('heroicon-o-photo')
                ->color('primary')
                ->visible(fn (): bool => (bool) auth()->user()?->is_admin)
                ->disabled(function (): bool {
                    /** @var ContentVersion $record */
                    $record = $this->record;

                    return $record->images()->active()->exists();
                })
                ->modalHeading('Generate Gambar dengan Gemini AI')
                ->modalDescription('Gambar akan dihasilkan via n8n, diubah ukurannya ke 1080×1350 px (JPEG 92), disimpan permanen di server, dan TIDAK dipublikasikan otomatis.')
                ->modalSubmitActionLabel('Ya, Generate Gambar')
                ->schema(function (): array {
                    /** @var ContentVersion $record */
                    $record = $this->record;

                    $manager = app(ImageGeneratorManager::class);
                    $defaultProvider = $manager->defaultProvider();
                    $defaultModel = $manager->defaultModel($defaultProvider);
                    $modelOptions = $manager->modelOptions($defaultProvider);
                    $isKnownModel = array_key_exists($defaultModel, $modelOptions);

                    $defaultPrompt = app(ImagePromptBuilder::class)->build(
                        $record,
                        ImagePromptBuilder::FORMAT_INSTAGRAM_FEED
                    );

                    return [
                        Select::make('provider')
                            ->label('AI Provider')
                            ->options($manager->enabledProviderOptions())
                            ->default($defaultProvider)
                            ->helperText('Saat ini aktif: Google Gemini via n8n. ChatGPT/OpenAI siap ditambahkan pada tahap berikutnya.')
                            ->required(),

                        Select::make('model_preset')
                            ->label('Model AI Image')
                            ->options($modelOptions + ['__custom__' => 'Custom Model ID...'])
                            ->default($isKnownModel ? $defaultModel : '__custom__')
                            ->required(),

                        TextInput::make('custom_model')
                            ->label('Custom Model ID (isi jika memilih Custom)')
                            ->placeholder('contoh: gemini-2.5-flash-image')
                            ->default($isKnownModel ? '' : $defaultModel)
                            ->maxLength(100),

                        Select::make('format_preset')
                            ->label('Format & Ukuran Target')
                            ->options(collect(ImagePromptBuilder::presets())->mapWithKeys(
                                fn (array $preset, string $key): array => [$key => $preset['label']]
                            )->all())
                            ->default(ImagePromptBuilder::FORMAT_INSTAGRAM_FEED)
                            ->required(),

                        Textarea::make('prompt')
                            ->label('Prompt Visual (otomatis dari Visual Brief & Brand, dapat disesuaikan)')
                            ->rows(10)
                            ->default($defaultPrompt)
                            ->required()
                            ->maxLength(8000),
                    ];
                })
                ->action(function (array $data, ContentImageService $service): void {
                    abort_unless((bool) auth()->user()?->is_admin, 403);

                    /** @var ContentVersion $record */
                    $record = $this->record;

                    $model = ($data['model_preset'] ?? '') === '__custom__'
                        ? trim((string) ($data['custom_model'] ?? ''))
                        : (string) ($data['model_preset'] ?? '');

                    try {
                        $service->queueGeneration($record, [
                            'provider' => (string) $data['provider'],
                            'model' => $model,
                            'format_preset' => (string) $data['format_preset'],
                            'prompt' => (string) $data['prompt'],
                        ], auth()->id());

                        Notification::make()
                            ->title('Generasi gambar masuk antrean')
                            ->body('Proses berjalan di background (Redis queue). Tabel AI Generated Images di bawah akan auto-refresh setiap 5 detik.')
                            ->success()
                            ->send();
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->title('Generasi gambar tidak dapat dijalankan')
                            ->body($exception->getMessage())
                            ->warning()
                            ->send();
                    }
                }),
        ];
    }
}
