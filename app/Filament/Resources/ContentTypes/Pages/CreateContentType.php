<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentTypes\Pages;

use App\Actions\ContentTypes\SaveContentType;
use App\Filament\Resources\ContentTypes\ContentTypeResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateContentType extends CreateRecord
{
    protected static string $resource = ContentTypeResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveContentType::class)->handle(null, $data);
    }
}
