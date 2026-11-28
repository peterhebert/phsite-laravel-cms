<?php

declare(strict_types=1);

use App\Enums\FieldType;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\Language;
use App\Models\OptionList;
use App\Models\OptionListItem;
use App\Models\SiteSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    $this->type = ContentType::factory()->create();
    $this->content = Content::factory()->create(['content_type_id' => $this->type->id, 'fields' => ['copyright' => 'ACME', 'orphan' => 'x']]);
    assignCustomField(Field::factory()->create(['handle' => 'description', 'translatable' => true]), $this->type);
    assignCustomField(Field::factory()->create(['handle' => 'copyright', 'translatable' => false]), $this->type, position: 2);
});

function translateDescription(Content $content, string $locale, mixed $value): void
{
    ContentTranslation::factory()->for($content)->create(['locale' => $locale, 'fields' => ['description' => $value]]);
}

it('returns the requested locale when present', function (): void {
    translateDescription($this->content, 'en', 'Hello');
    translateDescription($this->content, 'fr', 'Bonjour');

    expect($this->content->fresh()->customValue('description', 'fr'))->toBe('Bonjour');
});

it('falls back to the default locale for missing, empty and whitespace values', function (mixed $frValue): void {
    translateDescription($this->content, 'en', 'Hello');
    translateDescription($this->content, 'fr', $frValue);

    expect($this->content->fresh()->customValue('description', 'fr'))->toBe('Hello');
})->with(['empty' => [''], 'spaces' => ['   '], 'null' => [null], 'empty array' => [[]]]);

it('falls back when only the default locale has a translation row', function (): void {
    translateDescription($this->content, 'en', 'Hello');

    expect($this->content->fresh()->customValue('description', 'fr'))->toBe('Hello');
});

it('treats zero-like values as values', function (mixed $value): void {
    translateDescription($this->content, 'en', 'Hello');
    translateDescription($this->content, 'fr', $value);

    expect($this->content->fresh()->customValue('description', 'fr'))->toBe($value);
})->with(['0', 0, false]);

it('uses the application locale by default', function (): void {
    translateDescription($this->content, 'en', 'Hello');
    translateDescription($this->content, 'fr', 'Bonjour');
    app()->setLocale('fr');

    expect($this->content->fresh()->customValue('description'))->toBe('Bonjour');
});

it('ignores locale for neutral fields', function (): void {
    $content = $this->content->fresh();

    expect($content->customValue('copyright', 'fr'))->toBe('ACME')->and($content->customValue('copyright', 'en'))->toBe('ACME');
});

it('returns null when nothing is set and hides unassigned values', function (): void {
    $content = $this->content->fresh();

    expect($content->customValue('description', 'fr'))->toBeNull()
        ->and($content->customValue('orphan'))->toBeNull()
        ->and($content->customFields('en'))->toBe(['copyright' => 'ACME']);
});

it('returns all assigned values keyed by handle with fallback', function (): void {
    translateDescription($this->content, 'en', 'Hello');

    expect($this->content->fresh()->customFields('fr'))->toBe(['description' => 'Hello', 'copyright' => 'ACME']);
});

it('resolves every field with at most one translations query', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'extra', 'translatable' => true]), $this->type, position: 3);
    translateDescription($this->content, 'en', 'Hello');
    $content = Content::query()->findOrFail($this->content->id);
    $content->assignedFields();

    DB::enableQueryLog();
    $content->customFields('fr');
    $content->customValue('description', 'fr');
    $queries = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'content_translations'));
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1);
});

it('does not expose list values that are no longer options', function (): void {
    $list = OptionList::factory()->create();
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 'a']);
    assignCustomField(Field::factory()->create(['handle' => 'style', 'type' => FieldType::List, 'option_list_id' => $list->id, 'translatable' => false]), $this->type, position: 3);
    assignCustomField(Field::factory()->create(['handle' => 'styles', 'type' => FieldType::List, 'option_list_id' => $list->id, 'multiple' => true, 'translatable' => false]), $this->type, position: 4);
    $this->content->update(['fields' => ['style' => 'gone', 'styles' => ['a', 'gone']]]);
    $content = $this->content->fresh();

    expect($content->customValue('style'))->toBeNull()->and($content->customValue('styles'))->toBe(['a']);
});

it('falls back for site settings and for users', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'tagline', 'translatable' => true]), 'site', 1);
    assignCustomField(Field::factory()->create(['handle' => 'nickname', 'translatable' => true]), 'user');
    $site = SiteSettings::get();
    $site->update(['fields' => ['tagline' => ['en' => 'Hi', 'fr' => '  ']]]);
    $user = User::factory()->create(['fields' => ['nickname' => 'Bob']]);

    expect(SiteSettings::get()->customValue('tagline', 'fr'))->toBe('Hi')
        ->and($user->customValue('nickname', 'fr'))->toBe('Bob');
});
