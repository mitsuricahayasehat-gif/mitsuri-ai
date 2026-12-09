<?php

namespace App\Filament\Resources\Campaigns\Tables;

use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CampaignsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Campaign')
                    ->description(fn ($record) => $record->slug)
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->wrap(),

                TextColumn::make('brand.name')
                    ->label('Brand')
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('campaign_type')
                    ->label('Jenis Campaign')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'promotion' => 'Promosi',
                        'seasonal' => 'Musiman',
                        'branding' => 'Branding',
                        'education' => 'Edukasi',
                        'engagement' => 'Engagement',
                        default => ucfirst((string) $state),
                    })
                    ->color('info'),

                TextColumn::make('start_date')
                    ->label('Mulai')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('end_date')
                    ->label('Berakhir')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('budget')
                    ->label('Anggaran')
                    ->numeric(decimalPlaces: 0)
                    ->prefix(fn ($record) =>
                        $record->currency === 'IDR'
                            ? 'Rp '
                            : $record->currency . ' '
                    )
                    ->sortable()
                    ->placeholder('Belum diatur'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'draft' => 'Draft',
                        'active' => 'Aktif',
                        'paused' => 'Dijeda',
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        default => ucfirst((string) $state),
                    })
                    ->color(fn ($state) => match ($state) {
                        'draft' => 'gray',
                        'active' => 'success',
                        'paused' => 'warning',
                        'completed' => 'info',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('updated_at')
                    ->label('Terakhir Diubah')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('brand_id')
                    ->label('Brand')
                    ->relationship('brand', 'name'),

                SelectFilter::make('campaign_type')
                    ->label('Jenis Campaign')
                    ->options([
                        'promotion' => 'Promosi',
                        'seasonal' => 'Musiman',
                        'branding' => 'Branding',
                        'education' => 'Edukasi',
                        'engagement' => 'Engagement',
                    ]),

                SelectFilter::make('status')
                    ->label('Status Campaign')
                    ->options([
                        'draft' => 'Draft',
                        'active' => 'Aktif',
                        'paused' => 'Dijeda',
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                    ]),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail'),
                EditAction::make()->label('Edit'),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada campaign')
            ->emptyStateDescription(
                'Buat campaign untuk mulai merencanakan konten marketing.'
            );
    }
}
