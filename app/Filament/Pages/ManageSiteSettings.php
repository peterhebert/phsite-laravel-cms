<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Settings\UpdateSiteSettings;
use App\Filament\Support\CustomFieldSchemaBuilder;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Language;
use App\Models\SiteSettings;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class ManageSiteSettings extends Page implements HasForms
{
    protected string $view = 'filament.pages.manage-site-settings';

    protected static ?string $slug = 'site-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 10;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows('manage-settings');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(Gate::allows('manage-settings'), 403);

        $this->fillFromSettings();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('settings')->tabs([
                    Tab::make('General')->schema([
                        ...$this->translatableInputs('title', 255, true),
                        ...$this->translatableInputs('subtitle', 255),
                        ...$this->translatableInputs('keywords', 500),
                        Select::make('theme')->options(fn (): array => $this->themes())->required(),
                        Select::make('timezone')->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->searchable()->required(),
                        Select::make('default_locale')->options(fn (): array => $this->activeLanguageOptions())->required(),
                    ]),
                    Tab::make('Content')->schema([
                        Select::make('home_content_id')->options(fn (): array => $this->homeOptions())->searchable()->placeholder('Automatic'),
                        Select::make('default_content_type_id')->options(fn (): array => ContentType::query()->pluck('handle', 'id')->all()),
                        TextInput::make('posts_per_page')->numeric()->integer()->minValue(1)->maxValue(100)->required(),
                        TextInput::make('thumbs_per_page')->numeric()->integer()->minValue(1)->maxValue(200)->required(),
                    ]),
                    Tab::make('Media')->schema([
                        Repeater::make('image_sizes')
                            ->reorderable(false)
                            ->minItems(4)
                            ->maxItems(20)
                            ->addActionLabel(__('cms.media.add_preset'))
                            ->helperText(__('cms.media.preset_help'))
                            ->deleteAction(fn (Action $action): Action => $action->hidden(
                                fn (array $arguments, Repeater $component): bool => in_array(
                                    $component->getRawItemState($arguments['item'])['handle'] ?? null,
                                    UpdateSiteSettings::REQUIRED_PRESETS,
                                    true,
                                ),
                            ))
                            ->schema([
                                TextInput::make('handle')
                                    ->required()
                                    ->regex('/^[a-z][a-z0-9_]{0,29}$/')
                                    ->distinct()
                                    ->disabled(fn (?string $state): bool => in_array($state, UpdateSiteSettings::REQUIRED_PRESETS, true))
                                    ->dehydrated(),
                                Select::make('mode')
                                    ->options(['scale' => __('cms.media.mode_scale'), 'crop' => __('cms.media.mode_crop')])
                                    ->required()
                                    ->live(),
                                TextInput::make('width')->numeric()->integer()->minValue(16)->maxValue(4096)->required(),
                                TextInput::make('height')
                                    ->numeric()->integer()->minValue(16)->maxValue(4096)
                                    ->visible(fn ($get): bool => $get('mode') === 'crop')
                                    ->required(fn ($get): bool => $get('mode') === 'crop'),
                            ])->columns(4),
                    ]),
                    Tab::make('People')->schema([
                        Select::make('webmaster_id')->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all()),
                        Select::make('editor_id')->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all()),
                    ]),
                    ...$this->customFieldsTab(),
                ])->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(Gate::allows('manage-settings'), 403);

        $data = $this->form->getState();

        app(UpdateSiteSettings::class)->handle($data);

        $this->fillFromSettings();

        Notification::make()->success()->title(__('cms.settings.saved'))->send();
    }

    private function fillFromSettings(): void
    {
        $settings = SiteSettings::get();

        $presets = [];
        foreach ($settings->imagePresets() as $handle => $preset) {
            $presets[] = ['handle' => $handle, 'mode' => $preset->mode->value, 'width' => $preset->width, 'height' => $preset->height];
        }

        $homeId = $settings->home_content_id;
        if ($homeId !== null && ! Content::query()->whereKey($homeId)->exists()) {
            $homeId = null;
        }

        $this->form->fill([
            'title' => $settings->getTranslations('title'),
            'subtitle' => $settings->getTranslations('subtitle'),
            'keywords' => $settings->getTranslations('keywords'),
            'theme' => $settings->theme,
            'timezone' => $settings->timezone,
            'default_locale' => $settings->default_locale,
            'home_content_id' => $homeId,
            'default_content_type_id' => $settings->default_content_type_id,
            'posts_per_page' => $settings->posts_per_page,
            'thumbs_per_page' => $settings->thumbs_per_page,
            'image_sizes' => $presets,
            'webmaster_id' => $settings->webmaster_id,
            'editor_id' => $settings->editor_id,
            ...$this->customFieldState($settings),
        ]);
    }

    /**
     * The "Custom fields" tab, present only when site fields are assigned (spec 03 section 3.5).
     *
     * @return list<Tab>
     */
    private function customFieldsTab(): array
    {
        $inputs = CustomFieldSchemaBuilder::for('site', 1);

        return $inputs === [] ? [] : [Tab::make(__('cms.fields.custom_fields'))->schema($inputs)];
    }

    /**
     * Stored values for the assigned site fields: neutral ones flat, translatable ones per locale
     * exactly as stored (no fallback in the form, so a blank stays blank).
     *
     * @return array{fields: array<string, mixed>, translatable_fields: array<string, array<string, mixed>>}
     */
    private function customFieldState(SiteSettings $settings): array
    {
        $stored = (array) ($settings->fields ?? []);
        $state = ['fields' => [], 'translatable_fields' => []];

        foreach ($settings->assignedFields() as $handle => $assignment) {
            $value = $stored[$handle] ?? null;

            if (! $assignment->field->translatable) {
                $state['fields'][$handle] = $value;

                continue;
            }

            foreach (is_array($value) && ! array_is_list($value) ? $value : [] as $locale => $localeValue) {
                $state['translatable_fields'][$locale][$handle] = $localeValue;
            }
        }

        return $state;
    }

    /**
     * One input per active language, stored as {locale: value}.
     *
     * @return list<TextInput>
     */
    private function translatableInputs(string $attribute, int $max, bool $requiredForDefault = false): array
    {
        return Language::query()->active()->get()->map(
            fn (Language $language): TextInput => TextInput::make("{$attribute}.{$language->code}")
                ->label(ucfirst($attribute).' ('.$language->name().')')
                ->maxLength($max)
                ->required($requiredForDefault && $language->code === Language::defaultCode()),
        )->all();
    }

    /**
     * @return array<string, string>
     */
    private function themes(): array
    {
        $names = collect(File::directories(resource_path('views/themes')))->map(fn (string $dir): string => basename($dir))->all();

        return array_combine($names, $names);
    }

    /**
     * @return array<string, string>
     */
    private function activeLanguageOptions(): array
    {
        return Language::query()->active()->get()->mapWithKeys(fn (Language $l): array => [$l->code => $l->name()])->all();
    }

    /**
     * @return array<int, string>
     */
    private function homeOptions(): array
    {
        return Content::query()->whereNull('parent_id')->with('translations')->limit(200)->get()
            ->mapWithKeys(fn (Content $c): array => [$c->id => (string) ($c->translations->firstWhere('locale', Language::defaultCode())?->title ?? "#{$c->id}")])
            ->all();
    }
}
