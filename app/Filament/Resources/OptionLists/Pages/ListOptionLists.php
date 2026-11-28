<?php

declare(strict_types=1);

namespace App\Filament\Resources\OptionLists\Pages;

use App\Filament\Resources\OptionLists\OptionListResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOptionLists extends ListRecords
{
    protected static string $resource = OptionListResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
