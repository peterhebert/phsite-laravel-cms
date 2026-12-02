<?php

declare(strict_types=1);

use App\Actions\Content\SaveContent;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Unit');

/**
 * Fake the media disks and create the default `en` language so `SiteSettings::get()` can seed itself.
 */
function mediaFixtures(): void
{
    Storage::fake('media');
    Storage::fake('media_cache');

    if (! Language::query()->where('code', 'en')->exists()) {
        Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    }
}

/**
 * Create the default `en` and an active `fr` language plus the seeded-like content types.
 *
 * @return array{page: ContentType, blog: ContentType, entry: ContentType, gallery: ContentType}
 */
function contentFixtures(): array
{
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);

    $blog = ContentType::factory()->create(['handle' => 'blog', 'template' => 'content.blog', 'is_index' => true]);

    return [
        'page' => ContentType::factory()->create(['handle' => 'static_page', 'template' => 'content.static_page', 'has_blocks' => true]),
        'blog' => $blog,
        'entry' => ContentType::factory()->create(['handle' => 'blog_entry', 'template' => 'content.blog_entry', 'parent_type_id' => $blog->id]),
        'gallery' => ContentType::factory()->create(['handle' => 'gallery', 'template' => 'content.gallery', 'is_index' => true]),
    ];
}

/**
 * Build a content with a published (by default) translation whose path is derived from its parent.
 *
 * @param  array<string, mixed>  $attributes  translation attributes
 */
function makeContent(ContentType $type, string $slug, ?Content $parent = null, string $locale = 'en', array $attributes = [], bool $published = true): Content
{
    $content = Content::factory()->create(['content_type_id' => $type->id, 'parent_id' => $parent?->id]);
    $parentPath = $parent?->translations()->where('locale', $locale)->value('path');

    $factory = ContentTranslation::factory();
    $factory = $published ? $factory->published() : $factory;
    $factory->create([
        'content_id' => $content->id,
        'locale' => $locale,
        'title' => ucfirst($slug),
        'slug' => $slug,
        'path' => $parentPath ? $parentPath.'/'.$slug : $slug,
        ...$attributes,
    ]);

    return $content;
}

/**
 * Create content through SaveContent as `$this->actor` (default type: `$this->types['page']`).
 *
 * @param  array<string, mixed>  $translations  locale => translation attributes
 */
function savePage(array $translations, ?int $parentId = null, ?int $typeId = null): Content
{
    return app(SaveContent::class)->handle(test()->actor, null, [
        'content_type_id' => $typeId ?? test()->types['page']->id,
        'parent_id' => $parentId,
        'translations' => $translations,
    ]);
}

/**
 * Assign a field to an owner (a model, or an owner alias plus id) and return the assignment.
 */
function assignCustomField(
    Field $field,
    Model|string $owner,
    ?int $ownerId = null,
    bool $required = false,
    int $position = 1,
): FieldAssignment {
    return FieldAssignment::factory()
        ->forOwner($owner, $ownerId)
        ->create(['field_id' => $field->id, 'required' => $required, 'position' => $position]);
}
