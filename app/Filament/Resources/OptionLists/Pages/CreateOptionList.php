<?php

declare(strict_types=1);

namespace App\Filament\Resources\OptionLists\Pages;

use App\Actions\Fields\SaveOptionList;
use App\Filament\Resources\OptionLists\OptionListResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOptionList extends CreateRecord
{
    protected static string $resource = OptionListResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveOptionList::class)->handle(
            null,
            ['handle' => $data['handle'] ?? null, 'label' => $data['label'] ?? []],
            array_values($data['items'] ?? []),
        );
    }
}
