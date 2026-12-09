<?php

namespace App\Filament\Resources\Brands\Tables;

use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BrandsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('logo_path')
                    ->label('Logo')
                    ->getStateUsing(
                        fn ($record) => $record->logo_path
                            ? asset($record->logo_path)
                            : null
                    )
                    ->imageHeight(55),

                TextColumn::make('name')
                    ->label('Nama Brand')
                    ->description(fn ($record) => $record->slug)
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->wrap(),

                TextColumn::make('instagram_username')
                    ->label('Instagram')
                    ->formatStateUsing(fn ($state) => '@' . ltrim($state, '@'))
                    ->searchable()
                    ->placeholder('-'),

                TextColumn::make('whatsapp')
                    ->label('WhatsApp')
                    ->searchable()
                    ->copyable()
                    ->placeholder('-'),

                TextColumn::make('website')
                    ->label('Website')
                    ->searchable()
                    ->wrap()
                    ->placeholder('-'),

                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(
                        fn ($state) => $state ? 'Aktif' : 'Nonaktif'
                    )
                    ->color(
                        fn ($state) => $state ? 'success' : 'danger'
                    ),

                TextColumn::make('updated_at')
                    ->label('Terakhir Diubah')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status Brand')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Detail'),

                EditAction::make()
                    ->label('Edit'),
            ])
            ->toolbarActions([])
            ->defaultSort('name', 'asc')
            ->emptyStateHeading('Belum ada brand')
            ->emptyStateDescription(
                'Tambahkan brand untuk mulai mengelola konten.'
            );
    }
}
