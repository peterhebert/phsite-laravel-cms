<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Enums\FieldDataType;
use App\Enums\FieldType;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use App\Models\Media;
use App\Models\OptionListItem;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * The form side of the custom field engine (spec 03 section 3.5): turns the fields assigned to an
 * owner into Filament inputs. Validation here is UX only; SaveCustomFieldValues is authoritative.
 */
final class CustomFieldSchemaBuilder
{
    /** Toolbar limited to the Purify `cms_richtext` profile. */
    public const RICHTEXT_TOOLBAR = [
        ['bold', 'italic', 'underline', 'strike', 'link'],
        ['h2', 'h3'],
        ['bulletList', 'orderedList', 'blockquote', 'codeBlock'],
        ['undo', 'redo'],
    ];

    /**
     * Language-neutral inputs; state path "{$statePathPrefix}.{handle}".
     *
     * @return list<Component>
     */
    public static function neutral(string $ownerType, ?int $ownerId, string $statePathPrefix = 'fields'): array
    {
        return self::components(self::assignments($ownerType, $ownerId, false), $statePathPrefix, null);
    }

    /**
     * Translatable inputs for one locale; state path "{$statePathPrefix}.{handle}".
     *
     * @return list<Component>
     */
    public static function translatable(string $ownerType, ?int $ownerId, string $locale, string $statePathPrefix): array
    {
        return self::components(self::assignments($ownerType, $ownerId, true), $statePathPrefix, $locale);
    }

    /**
     * Every assigned field for owners edited in one form (users, site): neutral inputs flat,
     * translatable inputs nested by locale in tabs. Users have no translations, so all are flat.
     *
     * @return list<Component>
     */
    public static function for(string $ownerType, ?int $ownerId): array
    {
        if ($ownerType === 'user') {
            return self::components(self::assignments($ownerType, $ownerId, null), 'fields', null);
        }

        $components = self::neutral($ownerType, $ownerId);

        $tabs = Language::query()->active()->get()->map(function (Language $language) use ($ownerType, $ownerId): ?Tab {
            $inputs = self::translatable($ownerType, $ownerId, $language->code, "translatable_fields.{$language->code}");

            return $inputs === [] ? null : Tab::make($language->code)->label($language->name())->schema($inputs);
        })->filter()->values()->all();

        if ($tabs !== []) {
            $components[] = Tabs::make("custom_fields_{$ownerType}")->tabs($tabs)->columnSpanFull();
        }

        return $components;
    }

    /**
     * @return list<FieldAssignment>
     */
    private static function assignments(string $ownerType, ?int $ownerId, ?bool $translatable): array
    {
        return FieldAssignment::query()
            ->forOwner($ownerType, $ownerId)
            ->with('field.optionList.items')
            ->get()
            ->filter(fn (FieldAssignment $assignment): bool => $translatable === null || $assignment->field->translatable === $translatable)
            ->values()
            ->all();
    }

    /**
     * @param  list<FieldAssignment>  $assignments
     * @return list<Component>
     */
    private static function components(array $assignments, string $prefix, ?string $locale): array
    {
        return array_map(function (FieldAssignment $assignment) use ($prefix, $locale): Component {
            $field = $assignment->field;
            $component = self::input($field, "{$prefix}.{$field->handle}")
                ->label($field->localizedLabel())
                ->required($assignment->required)
                ->rules(self::uxRules($field, $assignment->required));

            if ($locale !== null && $locale !== Language::defaultCode()) {
                $component->hint(__('cms.fields.fallback_hint', ['language' => (new Language(['code' => Language::defaultCode()]))->name()]));
            }

            return $component;
        }, $assignments);
    }

    /**
     * Filament-side rules (UX only): the definition's own rules minus the leading required/nullable,
     * which Filament derives from ->required().
     *
     * @return list<mixed>
     */
    private static function uxRules(Field $field, bool $required): array
    {
        $rules = $field->validationRules($required, $field->handle)[$field->handle];

        return array_values(array_slice($rules, 1));
    }

    private static function input(Field $field, string $statePath): Component
    {
        $rules = $field->rules ?? [];

        return match ($field->type) {
            FieldType::Text => self::textInput($statePath, $rules),
            FieldType::Textarea => Textarea::make($statePath)->rows(4)->maxLength((int) ($rules['max'] ?? 65535)),
            FieldType::Richtext => RichEditor::make($statePath)
                ->toolbarButtons(self::RICHTEXT_TOOLBAR)
                ->fileAttachments(false),
            FieldType::List => self::listInput($field, $statePath),
            FieldType::Media => MediaSelect::make($statePath),
            FieldType::Directory => Select::make($statePath)
                ->options(fn (): array => self::directoryOptions())
                ->searchable(),
        };
    }

    /**
     * @param  array<string, mixed>  $rules
     */
    private static function textInput(string $statePath, array $rules): TextInput
    {
        $input = TextInput::make($statePath)->maxLength((int) ($rules['exact'] ?? $rules['max'] ?? 255));

        return match (FieldDataType::tryFrom((string) ($rules['data_type'] ?? ''))) {
            FieldDataType::Email => $input->email(),
            FieldDataType::Url => $input->url(),
            FieldDataType::Numeric => $input->numeric(),
            FieldDataType::Integer, FieldDataType::Natural, FieldDataType::NaturalNoZero => $input->numeric()->integer(),
            default => $input,
        };
    }

    private static function listInput(Field $field, string $statePath): Component
    {
        $items = $field->optionList?->items ?? collect();
        $options = $items->mapWithKeys(fn (OptionListItem $item): array => [$item->value => $item->localizedLabel()])->all();

        if ($field->multiple) {
            return CheckboxList::make($statePath)->options($options);
        }

        return Radio::make($statePath)->options($options)->inline(count($options) <= 4);
    }

    /**
     * @return array<string, string>
     */
    private static function directoryOptions(): array
    {
        $directories = Media::query()->whereNotNull('directory')->where('directory', '!=', '')->distinct()->orderBy('directory')->pluck('directory');

        return ['/' => __('cms.fields.root_directory')] + $directories->mapWithKeys(fn (string $directory): array => [$directory => $directory])->all();
    }
}
