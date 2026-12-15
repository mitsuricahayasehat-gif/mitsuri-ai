<?php

namespace App\Filament\Resources\ContentVersions;

use App\Filament\Resources\ContentVersions\Pages\CreateContentVersion;
use App\Filament\Resources\ContentVersions\Pages\ListContentVersions;
use App\Filament\Resources\ContentVersions\Pages\ViewContentVersion;
use App\Filament\Resources\ContentVersions\RelationManagers\ImagesRelationManager;
use App\Filament\Resources\ContentVersions\Schemas\ContentVersionForm;
use App\Filament\Resources\ContentVersions\Schemas\ContentVersionInfolist;
use App\Filament\Resources\ContentVersions\Tables\ContentVersionsTable;
use App\Models\ContentVersion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ContentVersionResource extends Resource
{
    protected static ?string $model = ContentVersion::class;

    protected static string|BackedEnum|null $navigationIcon =
        Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Content Versions';

    public static function form(Schema $schema): Schema
    {
        return ContentVersionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ContentVersionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContentVersionsTable::configure($table);
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [
            ImagesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentVersions::route('/'),
            'create' => CreateContentVersion::route('/create'),
            'view' => ViewContentVersion::route('/{record}'),
        ];
    }
}
