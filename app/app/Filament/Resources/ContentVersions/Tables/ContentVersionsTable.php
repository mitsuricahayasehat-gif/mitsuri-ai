<?php

namespace App\Filament\Resources\ContentVersions\Tables;

use App\Models\Content;
use App\Models\ContentVersion;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentVersionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('content.title')->label('Content')->searchable()->sortable(),
                TextColumn::make('version_number')->label('Version')->badge()->sortable(),
                TextColumn::make('headline')->label('Headline')->limit(45)->placeholder('-')->searchable(),
                TextColumn::make('source')->label('Sumber')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'ai' ? 'AI' : 'Manual'),
                TextColumn::make('approval_status')->label('Approval')->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success', 'rejected' => 'danger', default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'approved' => 'Approved', 'rejected' => 'Rejected', default => 'Pending',
                    }),
                TextColumn::make('approvedBy.name')->label('Disetujui oleh')->placeholder('-'),
                TextColumn::make('approved_at')->label('Waktu Approval')->dateTime('d M Y H:i')->placeholder('-'),
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('source')->options(['manual' => 'Manual', 'ai' => 'AI Generated']),
                SelectFilter::make('approval_status')->label('Status Approval')->options([
                    'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected',
                ]),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')->icon('heroicon-o-check-circle')->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Setujui Content Version?')
                    ->modalDescription('Hanya versi terbaru yang dapat disetujui. Persetujuan tidak akan mempublikasikan konten secara otomatis.')
                    ->modalSubmitActionLabel('Ya, Approve')
                    ->visible(fn (ContentVersion $record): bool => $record->approval_status === 'pending')
                    ->action(function (ContentVersion $record): void {
                        abort_unless((bool) auth()->user()?->is_admin, 403);
                        try {
                            DB::transaction(function () use ($record): void {
                                $content = Content::query()->whereKey($record->content_id)->lockForUpdate()->firstOrFail();
                                $version = ContentVersion::query()
                                    ->where('content_id', $content->getKey())
                                    ->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
                                $latestVersionId = $content->versions()
                                    ->orderByDesc('version_number')->orderByDesc('id')->value('id');
                                if ((int) $latestVersionId !== (int) $version->getKey()) {
                                    throw ValidationException::withMessages([
                                        'approval' => 'Hanya versi terbaru yang dapat disetujui. Silakan review versi terbaru.',
                                    ]);
                                }
                                if ($version->approval_status !== 'pending') {
                                    throw ValidationException::withMessages([
                                        'approval' => 'Versi ini sudah pernah diproses.',
                                    ]);
                                }
                                $version->update([
                                    'approval_status' => 'approved',
                                    'approved_by' => auth()->id(),
                                    'approved_at' => now(),
                                    'rejection_reason' => null,
                                ]);
                                $content->update(['status' => 'approved']);
                            }, 3);
                            Notification::make()->title('Content Version berhasil disetujui')
                                ->body('Status Content menjadi Approved. Tidak ada publikasi otomatis.')
                                ->success()->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->title('Approval tidak dapat diproses')
                                ->body($exception->getMessage() ?: 'Versi mungkin sudah diproses atau bukan versi terbaru.')
                                ->warning()->send();
                        }
                    }),
                Action::make('reject')
                    ->label('Reject')->icon('heroicon-o-x-circle')->color('danger')
                    ->schema([
                        Textarea::make('rejection_reason')->label('Alasan penolakan')
                            ->required()->minLength(5)->maxLength(2000),
                    ])
                    ->modalHeading('Tolak Content Version?')
                    ->modalSubmitActionLabel('Ya, Reject')
                    ->visible(fn (ContentVersion $record): bool => $record->approval_status === 'pending')
                    ->action(function (ContentVersion $record, array $data): void {
                        abort_unless((bool) auth()->user()?->is_admin, 403);
                        try {
                            DB::transaction(function () use ($record, $data): void {
                                $content = Content::query()->whereKey($record->content_id)->lockForUpdate()->firstOrFail();
                                $version = ContentVersion::query()
                                    ->where('content_id', $content->getKey())
                                    ->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
                                $latestVersionId = $content->versions()
                                    ->orderByDesc('version_number')->orderByDesc('id')->value('id');
                                if ((int) $latestVersionId !== (int) $version->getKey()) {
                                    throw ValidationException::withMessages([
                                        'approval' => 'Hanya versi terbaru yang dapat ditolak. Silakan review versi terbaru.',
                                    ]);
                                }
                                if ($version->approval_status !== 'pending') {
                                    throw ValidationException::withMessages([
                                        'approval' => 'Versi ini sudah pernah diproses.',
                                    ]);
                                }
                                $version->update([
                                    'approval_status' => 'rejected',
                                    'approved_by' => null,
                                    'approved_at' => null,
                                    'rejection_reason' => $data['rejection_reason'],
                                ]);
                                $content->update(['status' => 'rejected']);
                            }, 3);
                            Notification::make()->title('Content Version ditolak')
                                ->body('Status Content menjadi Rejected. Buat versi baru untuk mengajukan revisi.')
                                ->success()->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->title('Reject tidak dapat diproses')
                                ->body($exception->getMessage() ?: 'Versi mungkin sudah diproses atau bukan versi terbaru.')
                                ->warning()->send();
                        }
                    }),
                ViewAction::make(),
            ]);
    }
}
