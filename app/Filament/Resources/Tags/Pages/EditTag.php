<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tags\Pages;

use App\Actions\Tags\DeleteTag;
use App\Filament\Resources\Tags\TagResource;
use App\Models\Tag;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTag extends EditRecord
{
    protected static string $resource = TagResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription(fn (Tag $record): string => __('cms.tags.delete_confirmation', ['count' => $record->contents()->count()]))
                ->using(function (Tag $record): bool {
                    app(DeleteTag::class)->handle($record);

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
        /** @var Tag $tag */
        $tag = $this->getRecord();
        $data['name'] = $tag->getTranslations('name');

        return $data;
    }
}
