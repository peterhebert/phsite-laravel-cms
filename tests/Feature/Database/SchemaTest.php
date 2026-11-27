<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

const PHASE_ONE_TABLES = [
    'site_settings', 'languages', 'users', 'content_types', 'media_types',
    'contents', 'content_translations', 'content_redirects', 'tags', 'content_tag',
    'media', 'media_translations', 'content_media', 'option_lists', 'option_list_items',
    'fields', 'field_assignments',
];

it('creates all 17 phase one tables and none of the forbidden ones', function (): void {
    foreach (PHASE_ONE_TABLES as $table) {
        expect(Schema::hasTable($table))->toBeTrue("missing table {$table}");
    }

    expect(Schema::hasTable('field_values'))->toBeFalse()
        ->and(Schema::hasTable('content_revisions'))->toBeFalse();
});

it('creates the expected columns', function (string $table, array $columns): void {
    expect(Schema::hasColumns($table, $columns))->toBeTrue();
})->with([
    'languages' => ['languages', ['code', 'is_default', 'is_active', 'position']],
    'users' => ['users', ['role', 'locale', 'timezone', 'fields']],
    'content_types' => ['content_types', ['handle', 'label', 'template', 'is_index', 'parent_type_id', 'show_on_home', 'in_feed', 'children_in_menu', 'has_blocks']],
    'media_types' => ['media_types', ['handle', 'label', 'mime_prefix']],
    'option_lists' => ['option_lists', ['handle', 'label']],
    'option_list_items' => ['option_list_items', ['option_list_id', 'value', 'label', 'position']],
    'fields' => ['fields', ['handle', 'type', 'label', 'rules', 'translatable', 'multiple', 'option_list_id']],
    'field_assignments' => ['field_assignments', ['field_id', 'owner_type', 'owner_id', 'required', 'position']],
    'contents' => ['contents', ['content_type_id', 'parent_id', 'user_id', 'position', 'show_in_nav', 'fields', 'deleted_at']],
    'content_translations' => ['content_translations', ['content_id', 'locale', 'title', 'subtitle', 'slug', 'path', 'meta_description', 'status', 'published_at', 'expires_at', 'fields', 'content_blocks', 'search_text']],
    'content_redirects' => ['content_redirects', ['locale', 'from_path', 'content_id']],
    'tags' => ['tags', ['slug', 'name']],
    'content_tag' => ['content_tag', ['content_id', 'tag_id']],
    'media' => ['media', ['media_type_id', 'disk', 'path', 'directory', 'is_external', 'external_url', 'mime_type', 'size_bytes', 'width', 'height', 'focal_x', 'focal_y', 'metadata', 'fields', 'is_published', 'uploaded_by', 'deleted_at']],
    'media_translations' => ['media_translations', ['media_id', 'locale', 'title', 'subtitle', 'description', 'alt_text', 'fields']],
    'content_media' => ['content_media', ['content_id', 'media_id', 'position']],
    'site_settings' => ['site_settings', ['theme', 'timezone', 'default_locale', 'home_content_id', 'default_content_type_id', 'posts_per_page', 'thumbs_per_page', 'image_sizes', 'webmaster_id', 'editor_id', 'title', 'subtitle', 'keywords', 'fields']],
]);

it('keeps publish state off contents', function (): void {
    expect(Schema::hasColumns('contents', ['status', 'published_at', 'expires_at']))->toBeFalse();
});

it('rolls every migration back without a foreign key error and migrates again', function (): void {
    Artisan::call('migrate:rollback');

    foreach (PHASE_ONE_TABLES as $table) {
        if ($table === 'users') {
            continue; // base starter-kit table is rolled back too, checked below
        }
        expect(Schema::hasTable($table))->toBeFalse("table {$table} still exists");
    }

    expect(Schema::hasColumn('users', 'role'))->toBeFalse();

    Artisan::call('migrate');

    expect(Schema::hasTable('content_translations'))->toBeTrue();
});
