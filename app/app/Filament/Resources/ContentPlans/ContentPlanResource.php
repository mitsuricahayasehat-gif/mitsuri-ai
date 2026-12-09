<?php

namespace App\Filament\Resources\ContentPlans;

use App\Filament\Resources\ContentPlans\Pages\CreateContentPlan;
use App\Filament\Resources\ContentPlans\Pages\EditContentPlan;
use App\Filament\Resources\ContentPlans\Pages\ListContentPlans;
use App\Filament\Resources\ContentPlans\Pages\ViewContentPlan;
use App\Filament\Resources\ContentPlans\Schemas\ContentPlanForm;
use App\Filament\Resources\ContentPlans\Schemas\ContentPlanInfolist;
use App\Filament\Resources\ContentPlans\Tables\ContentPlansTable;
use App\Models\ContentPlan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ContentPlanResource extends Resource
{
    protected static ?string $model = ContentPlan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return ContentPlanForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ContentPlanInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContentPlansTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentPlans::route('/'),
            'create' => CreateContentPlan::route('/create'),
            'view' => ViewContentPlan::route('/{record}'),
            'edit' => EditContentPlan::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
