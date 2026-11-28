<?php

declare(strict_types=1);

use App\Actions\Fields\SaveCustomFieldValues;
use App\Enums\FieldType;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\Language;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    Language::factory()->inactive()->create(['code' => 'de', 'position' => 3]);
    $this->type = ContentType::factory()->create();
    $this->content = Content::factory()->create(['content_type_id' => $this->type->id]);
    $this->en = ContentTranslation::factory()->for($this->content)->create(['locale' => 'en']);
    $this->fr = ContentTranslation::factory()->for($this->content)->create(['locale' => 'fr']);
});

function contentField(string $handle, bool $translatable, bool $required = false, array $attributes = []): Field
{
    $field = Field::factory()->create(array_merge(['handle' => $handle, 'translatable' => $translatable], $attributes));
    assignCustomField($field, test()->type, null, $required, Field::query()->count());

    return $field;
}

it('splits neutral and translatable values into the owning JSON columns', function (): void {
    contentField('copyright', false);
    contentField('body', true, attributes: ['type' => FieldType::Richtext]);

    app(SaveCustomFieldValues::class)->handle(
        $this->content,
        ['copyright' => 'ACME'],
        ['en' => ['body' => '<p>Hi</p>'], 'fr' => ['body' => '<p>Salut</p>']],
    );

    expect($this->content->fresh()->fields)->toBe(['copyright' => 'ACME'])
        ->and($this->en->fresh()->fields)->toBe(['body' => '<p>Hi</p>'])
        ->and($this->fr->fresh()->fields)->toBe(['body' => '<p>Salut</p>'])
        ->and(Schema::hasTable('field_values'))->toBeFalse();
});

it('merges into existing JSON and keeps orphan keys', function (): void {
    contentField('copyright', false);
    contentField('tagline', false);
    $this->content->update(['fields' => ['orphan' => 'keep', 'tagline' => 'same']]);

    app(SaveCustomFieldValues::class)->handle($this->content, ['copyright' => 'ACME']);

    expect($this->content->fresh()->fields)->toBe(['orphan' => 'keep', 'tagline' => 'same', 'copyright' => 'ACME']);
});

it('removes the key for empty values', function (): void {
    contentField('copyright', false);
    contentField('description', true);
    $this->content->update(['fields' => ['copyright' => 'ACME']]);
    $this->en->update(['fields' => ['description' => 'Old']]);

    app(SaveCustomFieldValues::class)->handle($this->content, ['copyright' => '  '], ['en' => ['description' => '']]);

    expect($this->content->fresh()->fields)->toBe([])
        ->and($this->en->fresh()->fields)->toBe([]);
});

it('skips locales without a translation row', function (): void {
    contentField('description', true);
    $this->fr->delete();

    app(SaveCustomFieldValues::class)->handle($this->content, [], ['fr' => ['description' => 'Bonjour'], 'en' => ['description' => 'Hello']]);

    expect(ContentTranslation::query()->where('locale', 'fr')->count())->toBe(0)
        ->and($this->en->fresh()->fields)->toBe(['description' => 'Hello']);
});

it('enforces required for every empty shape but not for the string zero', function (mixed $value): void {
    contentField('copyright', false, required: true);

    expect(fn () => app(SaveCustomFieldValues::class)->handle($this->content, ['copyright' => $value]))
        ->toThrow(ValidationException::class);
})->with(['empty' => [''], 'null' => [null], 'spaces' => ['   '], 'empty array' => [[]]]);

it('accepts zero for a required text field', function (): void {
    contentField('copyright', false, required: true);

    app(SaveCustomFieldValues::class)->handle($this->content, ['copyright' => '0']);

    expect($this->content->fresh()->fields)->toBe(['copyright' => '0']);
});

it('applies required per assignment and per translation row', function (): void {
    $field = Field::factory()->create(['handle' => 'description', 'translatable' => true]);
    $other = ContentType::factory()->create();
    assignCustomField($field, $this->type, required: true);
    assignCustomField($field, $other, required: false);
    $action = app(SaveCustomFieldValues::class);

    $optional = Content::factory()->create(['content_type_id' => $other->id]);
    ContentTranslation::factory()->for($optional)->create(['locale' => 'en']);
    $action->handle($optional, [], ['en' => ['description' => '']]);

    expect(fn () => $action->handle($this->content, [], ['en' => ['description' => 'ok'], 'fr' => ['description' => '']]))
        ->toThrow(ValidationException::class);
});
