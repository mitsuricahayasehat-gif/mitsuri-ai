<?php

namespace App\Filament\Resources\ContentVersions\RelationManagers;

use App\Models\ContentImage;
use App\Models\ContentVersion;
use App\Services\AI\ContentImageService;
use App\Services\AI\ImageGeneratorManager;
use App\Services\AI\ImagePromptBuilder;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class ImagesRelationManager extends RelationManager
{
    protected static string $relationship = 'images';

    protected static ?string $title = 'AI Generated Images';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('5s')
            ->columns([
                ImageColumn::make('preview')
                    ->label('Preview')
                    ->getStateUsing(fn (ContentImage $record): ?string => $record->previewUrl())
                    ->imageHeight(120)
                    ->placeholder('-'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        ContentImage::STATUS_APPROVED => 'success',
                        ContentImage::STATUS_READY => 'info',
                        ContentImage::STATUS_PENDING, ContentImage::STATUS_PROCESSING => 'warning',
                        ContentImage::STATUS_REJECTED, ContentImage::STATUS_FAILED => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        ContentImage::STATUS_PENDING => 'Pending',
                        ContentImage::STATUS_PROCESSING => 'Processing...',
                        ContentImage::STATUS_READY => 'Ready',
                        ContentImage::STATUS_APPROVED => 'Approved',
                        ContentImage::STATUS_REJECTED => 'Rejected',
                        ContentImage::STATUS_FAILED => 'Failed',
                        default => ucfirst($state),
                    })
                    ->description(function (ContentImage $record): ?string {
                        if ($record->status === ContentImage::STATUS_FAILED) {
                            return $record->metadata['error']['message'] ?? 'Generasi gambar gagal.';
                        }
                        if ($record->status === ContentImage::STATUS_REJECTED) {
                            return $record->metadata['approval']['rejection_reason'] ?? null;
                        }

                        return null;
                    })
                    ->wrap(),

                TextColumn::make('is_selected')
                    ->label('Utama')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Gambar Utama' : '-'),

                TextColumn::make('model')
                    ->label('Provider & Model')
                    ->description(fn (ContentImage $record): string => strtoupper($record->provider))
                    ->wrap(),

                TextColumn::make('dimensions')
                    ->label('Ukuran & File')
                    ->state(function (ContentImage $record): string {
                        if (! $record->width || ! $record->height) {
                            $targetW = $record->metadata['target_width'] ?? 1080;
                            $targetH = $record->metadata['target_height'] ?? 1350;

                            return "Target {$targetW}×{$targetH} px";
                        }

                        $kb = $record->file_size ? round($record->file_size / 1024, 1) . ' KB' : '-';

                        return "{$record->width}×{$record->height} px ({$kb})";
                    })
                    ->description(fn (ContentImage $record): string => (string) ($record->mime_type ?: 'image/jpeg')),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('openFull')
                    ->label('Lihat Penuh')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->visible(fn (ContentImage $record): bool => $record->hasFile())
                    ->url(fn (ContentImage $record): ?string => $record->previewUrl(), shouldOpenInNewTab: true),

                Action::make('selectPrimary')
                    ->label('Pilih Utama')
                    ->icon('heroicon-o-star')
                    ->color('primary')
                    ->visible(fn (ContentImage $record): bool => (bool) auth()->user()?->is_admin
                        && ! $record->is_selected
                        && $record->hasFile()
                        && in_array($record->status, [
                            ContentImage::STATUS_READY,
                            ContentImage::STATUS_APPROVED,
                        ], true))
                    ->action(function (ContentImage $record, ContentImageService $service): void {
                        abort_unless((bool) auth()->user()?->is_admin, 403);

                        try {
                            $service->selectPrimary($record);

                            Notification::make()
                                ->title('Gambar utama dipilih')
                                ->body('Gambar ini sekarang ditandai sebagai gambar utama untuk Content Version ini.')
                                ->success()
                                ->send();
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title('Tidak dapat memilih gambar utama')
                                ->body($exception->getMessage())
                                ->warning()
                                ->send();
                        }
                    }),

                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Setujui gambar ini?')
                    ->modalDescription('Persetujuan gambar tidak akan mempublikasikan konten ke media sosial secara otomatis.')
                    ->modalSubmitActionLabel('Ya, Approve')
                    ->visible(fn (ContentImage $record): bool => (bool) auth()->user()?->is_admin
                        && $record->hasFile()
                        && in_array($record->status, [
                            ContentImage::STATUS_READY,
                            ContentImage::STATUS_REJECTED,
                        ], true))
                    ->action(function (ContentImage $record, ContentImageService $service): void {
                        abort_unless((bool) auth()->user()?->is_admin, 403);

                        try {
                            $service->approve($record, (int) auth()->id());

                            Notification::make()
                                ->title('Gambar disetujui')
                                ->body('Status gambar menjadi Approved. Tidak ada publikasi otomatis.')
                                ->success()
                                ->send();
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title('Approval gagal')
                                ->body($exception->getMessage())
                                ->warning()
                                ->send();
                        }
                    }),

                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->modalHeading('Tolak gambar ini?')
                    ->modalSubmitActionLabel('Ya, Reject')
                    ->schema([
                        Textarea::make('rejection_reason')
                            ->label('Alasan penolakan')
                            ->required()
                            ->minLength(5)
                            ->maxLength(2000),
                    ])
                    ->visible(fn (ContentImage $record): bool => (bool) auth()->user()?->is_admin
                        && in_array($record->status, [
                            ContentImage::STATUS_READY,
                            ContentImage::STATUS_APPROVED,
                        ], true))
                    ->action(function (ContentImage $record, array $data, ContentImageService $service): void {
                        abort_unless((bool) auth()->user()?->is_admin, 403);

                        try {
                            $service->reject($record, (int) auth()->id(), (string) $data['rejection_reason']);

                            Notification::make()
                                ->title('Gambar ditolak')
                                ->body('Gunakan tombol Regenerate untuk membuat variasi gambar baru.')
                                ->success()
                                ->send();
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title('Penolakan gagal')
                                ->body($exception->getMessage())
                                ->warning()
                                ->send();
                        }
                    }),

                Action::make('regenerate')
                    ->label('Regenerate')
                    ->icon('heroicon-o-arrow-path')
                    ->color('info')
                    ->modalHeading('Regenerate Gambar Baru')
                    ->modalDescription('Membuat variasi gambar baru tanpa menghapus riwayat gambar sebelumnya.')
                    ->modalSubmitActionLabel('Generate Variasi Baru')
                    ->visible(fn (): bool => (bool) auth()->user()?->is_admin)
                    ->disabled(function (): bool {
                        /** @var ContentVersion $owner */
                        $owner = $this->getOwnerRecord();

                        return $owner->images()->active()->exists();
                    })
                    ->schema(function (ContentImage $record): array {
                        $manager = app(ImageGeneratorManager::class);
                        $modelOptions = $manager->modelOptions($record->provider);
                        $isKnownModel = array_key_exists($record->model, $modelOptions);

                        return [
                            Select::make('provider')
                                ->label('AI Provider')
                                ->options($manager->enabledProviderOptions())
                                ->default($record->provider ?: $manager->defaultProvider())
                                ->required(),

                            Select::make('model_preset')
                                ->label('Model Gemini Image')
                                ->options($modelOptions + ['__custom__' => 'Custom Model ID...'])
                                ->default($isKnownModel ? $record->model : '__custom__')
                                ->required(),

                            TextInput::make('custom_model')
                                ->label('Custom Model ID (opsional)')
                                ->placeholder('contoh: gemini-2.5-flash-image')
                                ->default($isKnownModel ? '' : $record->model)
                                ->maxLength(100),

                            Select::make('format_preset')
                                ->label('Ukuran Target')
                                ->options(collect(ImagePromptBuilder::presets())->mapWithKeys(
                                    fn (array $preset, string $key): array => [$key => $preset['label']]
                                )->all())
                                ->default((string) ($record->metadata['format_preset'] ?? ImagePromptBuilder::FORMAT_INSTAGRAM_FEED))
                                ->required(),

                            Textarea::make('prompt')
                                ->label('Prompt Gambar')
                                ->rows(8)
                                ->default($record->prompt)
                                ->required()
                                ->maxLength(8000),
                        ];
                    })
                    ->action(function (array $data, ContentImageService $service): void {
                        abort_unless((bool) auth()->user()?->is_admin, 403);

                        /** @var ContentVersion $owner */
                        $owner = $this->getOwnerRecord();

                        $model = ($data['model_preset'] ?? '') === '__custom__'
                            ? trim((string) ($data['custom_model'] ?? ''))
                            : (string) ($data['model_preset'] ?? '');

                        try {
                            $service->queueGeneration($owner, [
                                'provider' => (string) $data['provider'],
                                'model' => $model,
                                'format_preset' => (string) $data['format_preset'],
                                'prompt' => (string) $data['prompt'],
                            ], auth()->id());

                            Notification::make()
                                ->title('Regenerate gambar masuk antrean')
                                ->body('Gambar baru sedang diproses di background (auto-refresh setiap 5 detik).')
                                ->success()
                                ->send();
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title('Regenerate tidak dapat dijalankan')
                                ->body($exception->getMessage())
                                ->warning()
                                ->send();
                        }
                    }),
            ])
            ->toolbarActions([])
            ->emptyStateHeading('Belum ada gambar AI')
            ->emptyStateDescription('Klik tombol "Generate Image" di kanan atas untuk membuat gambar Instagram Feed 1080×1350 px.');
    }
}
