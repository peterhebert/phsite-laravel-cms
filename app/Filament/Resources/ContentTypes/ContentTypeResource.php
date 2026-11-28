<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentTypes;

use App\Filament\Resources\ContentTypes\Pages\CreateContentType;
use App\Filament\Resources\ContentTypes\Pages\EditContentType;
use App\Filament\Resources\ContentTypes\Pages\ListContentTypes;
use App\Filament\Resources\ContentTypes\Schemas\ContentTypeForm;
use App\Filament\Resources\ContentTypes\Tables\ContentTypesTable;
use App\Filament\Support\FieldAssignmentsRelationManager;
use App\Models\ContentType;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ContentTypeResource extends Resource
{
    protected static ?string $model = ContentType::class;

    protected static ?string $modelLabel = 'content type';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Structure';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return Gate::allows('manage-structure');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return ContentTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContentTypesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            FieldAssignmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentTypes::route('/'),
            'create' => CreateContentType::route('/create'),
            'edit' => EditContentType::route('/{record}/edit'),
        ];
    }
}
