<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentTypes\Pages;

use App\Actions\ContentTypes\DeleteContentType;
use App\Actions\ContentTypes\SaveContentType;
use App\Exceptions\ContentTypeRuleException;
use App\Filament\Resources\ContentTypes\ContentTypeResource;
use App\Models\ContentType;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditContentType extends EditRecord
{
    protected static string $resource = ContentTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->using(function (ContentType $record): bool {
                try {
                    app(DeleteContentType::class)->handle($record);
                } catch (ContentTypeRuleException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return false;
                }

                return true;
            }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ContentType $type */
        $type = $this->getRecord();
        $data['label'] = $type->getTranslations('label');

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ContentType $record */
        try {
            return app(SaveContentType::class)->handle($record, [...$record->only(['template']), ...$data]);
        } catch (ContentTypeRuleException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }

        return $record;
    }
}
