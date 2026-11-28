<?php

declare(strict_types=1);

namespace App\Filament\Resources\OptionLists\Pages;

use App\Actions\Fields\DeleteOptionList;
use App\Actions\Fields\SaveOptionList;
use App\Exceptions\OptionListInUseException;
use App\Filament\Resources\OptionLists\OptionListResource;
use App\Models\OptionList;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditOptionList extends EditRecord
{
    protected static string $resource = OptionListResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->using(function (OptionList $record): bool {
                try {
                    app(DeleteOptionList::class)->handle($record);
                } catch (OptionListInUseException $e) {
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
        /** @var OptionList $list */
        $list = $this->getRecord();

        $data['label'] = $list->getTranslations('label');
        $data['items'] = $list->items->map(fn ($item): array => [
            'persisted' => true,
            'value' => $item->value,
            'label' => $item->getTranslations('label'),
        ])->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var OptionList $record */
        return app(SaveOptionList::class)->handle(
            $record,
            ['label' => $data['label'] ?? []],
            array_values($data['items'] ?? []),
        );
    }
}
