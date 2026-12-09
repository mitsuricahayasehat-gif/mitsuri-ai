<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Models\Content;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class ContentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('brand.name')
                    ->label('Brand'),
                TextEntry::make('contentPlan.name')
                    ->label('Content plan')
                    ->placeholder('-'),
                TextEntry::make('campaign.name')
                    ->label('Campaign')
                    ->placeholder('-'),
                TextEntry::make('title'),
                TextEntry::make('slug'),
                TextEntry::make('content_type'),
                TextEntry::make('format'),
                TextEntry::make('brief')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('objective')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('target_audience')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('planned_date')
                    ->date()
                    ->placeholder('-'),
                TextEntry::make('status'),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('deleted_at')
                    ->dateTime()
                    ->visible(fn (Content $record): bool => $record->trashed()),
            ]);
    }
}
