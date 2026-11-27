<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function seedLanguages(): void
{
    foreach (['en' => true, 'fr' => false] as $code => $default) {
        DB::table('languages')->insert([
            'code' => $code, 'is_default' => $default, 'is_active' => true,
            'position' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

function insertUser(): int
{
    return DB::table('users')->insertGetId([
        'name' => 'U', 'email' => fake()->unique()->safeEmail(), 'password' => 'x',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function insertContentType(string $handle = 'static_page'): int
{
    return DB::table('content_types')->insertGetId([
        'handle' => $handle, 'label' => '{"en":"Page"}', 'template' => 'content.'.$handle,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function insertContent(?int $parentId = null): int
{
    static $userId = null;
    static $typeId = null;
    $userId = DB::table('users')->where('id', $userId)->exists() ? $userId : insertUser();
    $typeId = DB::table('content_types')->where('id', $typeId)->exists() ? $typeId : insertContentType('t'.uniqid());

    return DB::table('contents')->insertGetId([
        'content_type_id' => $typeId, 'parent_id' => $parentId, 'user_id' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function insertTranslation(int $contentId, string $locale, string $path): void
{
    DB::table('content_translations')->insert([
        'content_id' => $contentId, 'locale' => $locale, 'title' => 'T', 'slug' => $path,
        'path' => $path, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(fn () => seedLanguages());

it('enforces unique (locale, path) but allows the same path in another locale', function (): void {
    $a = insertContent();
    $b = insertContent();
    insertTranslation($a, 'en', 'about');

    expect(fn () => insertTranslation($b, 'en', 'about'))->toThrow(QueryException::class);

    insertTranslation($b, 'fr', 'about');

    expect(DB::table('content_translations')->count())->toBe(2);
});

it('enforces unique (content_id, locale)', function (): void {
    $a = insertContent();
    insertTranslation($a, 'en', 'one');

    expect(fn () => insertTranslation($a, 'en', 'two'))->toThrow(QueryException::class);
});

it('rejects a translation locale missing from languages', function (): void {
    $a = insertContent();

    expect(fn () => insertTranslation($a, 'xx', 'one'))->toThrow(QueryException::class);
});

it('blocks force deleting a parent that has children', function (): void {
    $parent = insertContent();
    insertContent($parent);

    expect(fn () => DB::table('contents')->where('id', $parent)->delete())->toThrow(QueryException::class);
});

it('nulls site_settings.home_content_id when the home content is force deleted', function (): void {
    $home = insertContent();
    DB::table('site_settings')->insert([
        'id' => 1, 'default_locale' => 'en', 'home_content_id' => $home,
        'image_sizes' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('contents')->where('id', $home)->delete();

    expect(DB::table('site_settings')->value('home_content_id'))->toBeNull();
});

it('prevents duplicate content/tag pivot rows and cascades on content delete', function (): void {
    $content = insertContent();
    $tag = DB::table('tags')->insertGetId(['slug' => 'demo', 'name' => '{"en":"Demo"}', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('content_tag')->insert(['content_id' => $content, 'tag_id' => $tag]);

    expect(fn () => DB::table('content_tag')->insert(['content_id' => $content, 'tag_id' => $tag]))
        ->toThrow(QueryException::class);

    DB::table('contents')->where('id', $content)->delete();

    expect(DB::table('content_tag')->count())->toBe(0);
});

it('enforces unique (field_id, owner_type, owner_id) on field assignments', function (): void {
    $field = DB::table('fields')->insertGetId([
        'handle' => 'body', 'type' => 'richtext', 'label' => '{"en":"Body"}',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $row = ['field_id' => $field, 'owner_type' => 'content_type', 'owner_id' => 1, 'created_at' => now(), 'updated_at' => now()];
    DB::table('field_assignments')->insert($row);

    expect(fn () => DB::table('field_assignments')->insert($row))->toThrow(QueryException::class);
});

it('blocks deleting an option list that a field uses', function (): void {
    $list = DB::table('option_lists')->insertGetId(['handle' => 'l', 'label' => '{"en":"L"}', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fields')->insert([
        'handle' => 'pick', 'type' => 'list', 'label' => '{"en":"Pick"}', 'option_list_id' => $list,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(fn () => DB::table('option_lists')->where('id', $list)->delete())->toThrow(QueryException::class);
});

it('defaults media focal point to the centre and content type has_blocks to false', function (): void {
    DB::table('media')->insert(['created_at' => now(), 'updated_at' => now()]);
    insertContentType('plain');

    expect((float) DB::table('media')->value('focal_x'))->toBe(0.5)
        ->and((float) DB::table('media')->value('focal_y'))->toBe(0.5)
        ->and((bool) DB::table('content_types')->value('has_blocks'))->toBeFalse();
});

it('defaults users to the editor role', function (): void {
    $id = insertUser();

    expect(DB::table('users')->where('id', $id)->value('role'))->toBe('editor');
});

it('keeps unique (disk, path) for media', function (): void {
    $row = ['disk' => 'media', 'path' => 'a.jpg', 'created_at' => now(), 'updated_at' => now()];
    DB::table('media')->insert($row);

    expect(fn () => DB::table('media')->insert($row))->toThrow(QueryException::class);
});
