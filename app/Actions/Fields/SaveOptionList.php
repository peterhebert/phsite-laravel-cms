<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Models\OptionList;
use App\Models\OptionListItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveOptionList
{
    /**
     * Create or update a value list and sync its items by `value` (spec 03 section 3.4).
     * Item order is the order of `$items`; positions are written 1..n.
     *
     * @param  array{handle?: string, label?: array<string, string|null>}  $data
     * @param  list<array{value: string, label: array<string, string|null>}>  $items
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(?OptionList $list, array $data, array $items): OptionList
    {
        Gate::authorize('manage-structure');

        $items = array_values($items);

        $validated = Validator::make(
            ['handle' => $list?->handle ?? ($data['handle'] ?? null), 'label' => $data['label'] ?? [], 'items' => $items],
            [
                'handle' => $list === null
                    ? ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_-]*$/', Rule::unique('option_lists', 'handle')]
                    : ['required'],
                'label' => ['required', 'array'],
                'label.*' => ['nullable', 'string', 'max:255'],
                'items' => ['array'],
                'items.*.value' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', 'distinct'],
                'items.*.label' => ['required', 'array'],
                'items.*.label.*' => ['nullable', 'string', 'max:255'],
            ],
        )->validate();

        return DB::transaction(function () use ($list, $validated, $items): OptionList {
            $list ??= new OptionList(['handle' => $validated['handle']]);
            $list->setTranslations('label', $this->cleanLabels($validated['label']));
            $list->save();

            $existing = $list->items()->get()->keyBy('value');
            $kept = [];

            foreach ($items as $index => $item) {
                $row = $existing->get($item['value']) ?? new OptionListItem(['option_list_id' => $list->id, 'value' => $item['value']]);
                $row->setTranslations('label', $this->cleanLabels($item['label']));
                $row->position = $index + 1;
                $row->save();
                $kept[] = $row->id;
            }

            OptionListItem::query()->where('option_list_id', $list->id)->whereNotIn('id', $kept)->delete();

            return $list->refresh();
        });
    }

    /**
     * @param  array<string, string|null>  $labels
     * @return array<string, string>
     */
    private function cleanLabels(array $labels): array
    {
        return array_filter(array_map(fn (?string $label): string => trim((string) $label), $labels), fn (string $label): bool => $label !== '');
    }
}
