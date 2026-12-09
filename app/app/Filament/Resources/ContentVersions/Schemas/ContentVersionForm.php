<?php

namespace App\Filament\Resources\ContentVersions\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class ContentVersionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('content_id')
                ->label('Content')
                ->relationship('content', 'title')
                ->required()
                ->searchable()
                ->preload(),

            Select::make('source')
                ->label('Sumber')
                ->options([
                    'manual' => 'Manual',
                    'ai' => 'AI Generated',
                ])
                ->default('manual')
                ->required(),

            TextInput::make('headline')
                ->label('Headline')
                ->maxLength(255),

            Textarea::make('caption')
                ->label('Caption')
                ->rows(8)
                ->columnSpanFull(),

            Textarea::make('script')
                ->label('Video Script')
                ->rows(8)
                ->columnSpanFull(),

            Textarea::make('visual_brief')
                ->label('Visual Brief')
                ->rows(5)
                ->columnSpanFull(),

            Textarea::make('call_to_action')
                ->label('Call To Action')
                ->rows(3)
                ->columnSpanFull(),

            Select::make('language')
                ->label('Bahasa')
                ->options([
                    'id' => 'Bahasa Indonesia',
                    'en' => 'English',
                ])
                ->default('id')
                ->required(),
        ])->columns(2);
    }
}
