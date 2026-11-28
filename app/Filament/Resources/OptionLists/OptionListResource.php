<?php

declare(strict_types=1);

namespace App\Filament\Resources\OptionLists;

use App\Filament\Resources\OptionLists\Pages\CreateOptionList;
use App\Filament\Resources\OptionLists\Pages\EditOptionList;
use App\Filament\Resources\OptionLists\Pages\ListOptionLists;
use App\Filament\Resources\OptionLists\Schemas\OptionListForm;
use App\Filament\Resources\OptionLists\Tables\OptionListsTable;
use App\Models\OptionList;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class OptionListResource extends Resource
{
    protected static ?string $model = OptionList::class;

    protected static ?string $modelLabel = 'value list';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'Structure';

    protected static ?int $navigationSort = 20;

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
        return OptionListForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OptionListsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOptionLists::route('/'),
            'create' => CreateOptionList::route('/create'),
            'edit' => EditOptionList::route('/{record}/edit'),
        ];
    }
}
