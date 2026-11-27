<?php

declare(strict_types=1);

namespace App\Filament\Resources\Languages\Pages;

use App\Actions\Languages\SaveLanguage;
use App\Filament\Resources\Languages\LanguageResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLanguage extends CreateRecord
{
    protected static string $resource = LanguageResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveLanguage::class)->handle(null, $data);
    }
}
