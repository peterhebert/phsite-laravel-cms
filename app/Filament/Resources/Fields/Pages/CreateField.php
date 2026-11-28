<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fields\Pages;

use App\Actions\Fields\SaveField;
use App\Filament\Resources\Fields\FieldResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateField extends CreateRecord
{
    protected static string $resource = FieldResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveField::class)->handle(null, $data);
    }
}
