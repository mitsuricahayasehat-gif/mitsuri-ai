<?php

namespace App\Filament\Resources\ContentVersions\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ContentVersionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('content.title')
                    ->label('Content')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('version_number')
                    ->label('Version')
                    ->badge()
                    ->sortable(),

                TextColumn::make('headline')
                    ->label('Headline')
                    ->limit(45)
                    ->placeholder('-')
                    ->searchable(),

                TextColumn::make('source')
                    ->label('Sumber')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string =>
                        $state === 'ai' ? 'AI' : 'Manual'
                    ),

                TextColumn::make('language')
                    ->label('Bahasa'),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->options([
                        'manual' => 'Manual',
                        'ai' => 'AI Generated',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
