<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fields\Pages;

use App\Actions\Fields\DeleteField;
use App\Actions\Fields\SaveField;
use App\Exceptions\FieldInUseException;
use App\Filament\Resources\Fields\FieldResource;
use App\Models\Field;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditField extends EditRecord
{
    protected static string $resource = FieldResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->using(function (Field $record): bool {
                try {
                    app(DeleteField::class)->handle($record);
                } catch (FieldInUseException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return false;
                }

                return true;
            }),
        ];
    }

    /**
     * Spatie stores `label` as JSON; the form needs the {locale: text} map.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Field $field */
        $field = $this->getRecord();
        $data['label'] = $field->getTranslations('label');

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Field $record */
        return app(SaveField::class)->handle($record, $data);
    }
}
