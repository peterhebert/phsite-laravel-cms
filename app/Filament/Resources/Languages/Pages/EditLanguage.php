<?php

declare(strict_types=1);

namespace App\Filament\Resources\Languages\Pages;

use App\Actions\Languages\SaveLanguage;
use App\Exceptions\LanguageInUseException;
use App\Filament\Resources\Languages\LanguageResource;
use App\Models\Language;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLanguage extends EditRecord
{
    protected static string $resource = LanguageResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            /** @var Language $record */
            return app(SaveLanguage::class)->handle($record, $data);
        } catch (LanguageInUseException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }
    }
}
