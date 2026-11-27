# 06f – Suggested Laravel Architecture: Local Files, Thumbnails, Directory Sync
> **Superseded in part by `07-stack-and-decisions.md`:** drop `site_id` from the `media` migration and make `path` unique on its own. Use `intervention/image-laravel` for resizing; do not use `spatie/laravel-medialibrary` (own `media` table kept).

> **No data migration (see `07-stack-and-decisions.md` §9):** legacy content is discarded; any "Data migration", "Migration:", "legacy password migration" or import steps in this file are reference only. Defaults are created by Laravel seeders.



Part of `06-media-and-settings.md`. Continued in `06f2-laravel-metadata-external-attachments.md`. This is a proposal derived from `06a`–`06c`; none of it has been built or tested.

## 1. Local file storage
- Filesystem disk `media` (e.g. `storage/app/public/media`, or S3). Keep originals and derivatives separate (`originals/…`, `derived/{size}/…`). Always go through `Storage::disk('media')`, never raw paths.
- Keep the disk as the folder hierarchy (as legacy does) and store the relative `path` on the row, with a unique index instead of REGEXP over `file_uri`.

```php
Schema::create('media', function (Blueprint $t) {
    $t->id();
    $t->foreignId('site_id')->constrained()->cascadeOnDelete();
    $t->enum('source', ['local', 'external'])->default('local');  // was external 0/1
    $t->string('path', 1000)->nullable();     // local: '/gallery/a.jpg', relative to disk root
    $t->string('url', 2000)->nullable();      // external only
    $t->string('mime_type', 150);             // full MIME (legacy stored only a category for external)
    $t->string('category', 20)->index();      // image|audio|video|text|application -> media type
    $t->unsignedBigInteger('size')->nullable();
    $t->unsignedInteger('width')->nullable();
    $t->unsignedInteger('height')->nullable();
    $t->string('sha1', 40)->nullable()->index();   // duplicate detection (new)
    $t->timestamp('captured_at')->nullable();      // EXIF DateTimeOriginal (was date_created)
    $t->json('exif')->nullable();                  // optional (legacy stored none)
    $t->string('poster_path', 1000)->nullable();   // pairing rule from list_files()
    $t->boolean('published')->default(true);
    $t->timestamps();
    $t->softDeletes();
    $t->unique(['site_id', 'path']);
});
```
Translations (`title`, `slug`, `subtitle`) live in `media_translations` (unique `(media_id, locale)`); replace comma-separated keywords with `tags` (see `02-database.md` section 7).

**Upload**: `StoreMediaRequest` with `file`, `directory`, `new_directory`.
- Directory validated by a custom rule that normalises the path and rejects `..`, null bytes and absolute paths.
- Allow-list by detected MIME and extension from `config/media.php` (ported from `mime_info.php`); drop active types (`js`, `swf`, `bin`, `dmg`, `html`, `php`) unless needed.
- Size limit from `config('media.max_kb')` (not only `upload_max_filesize`).
- Store with `Storage::putFileAs` using a sanitised name (slug + de-dup suffix), never the client name.

## 2. Thumbnails and resizing
- Intervention Image v3 or Spatie Media Library conversions.
- Sizes in site settings JSON `{thumb:120, small:255, medium:480, large:795}` with the same **longest-side** semantics, optional square crop, no upscaling.
- Generate on demand via a signed route, or pre-generate in a queued job; write `derived/{size}/{path}.jpg|webp`.
- `php artisan media:clear-cache {--size=}` replaces `cms/media/cache` and `reset_cache` (admin only, POST, never GET). Deleting a media row also deletes its derivatives (legacy leaks them).

## 3. Directory sync command
`php artisan media:sync {--path=} {--dry-run} {--prune} {--pair-posters} {--chunk=200}`

1. Walk `Storage::disk('media')->allFiles($path)`; skip dotfiles and `media.ignore` globs.
2. `--pair-posters` ports the legacy rule: an image sharing a stem with a non-image in the same folder is stored as that item's `poster_path`, not registered.
3. Look up existing paths in one `whereIn` per chunk, then dispatch `RegisterMediaFile` per unknown path: extract metadata (see `06f2`), create `Media`, default-locale translation, mapped field values.
4. `--dry-run` prints the list (the legacy page was only a report plus side effects).
5. `--prune` soft-deletes rows whose file is gone (legacy never did).
6. Expose the same job from an admin button and optionally the scheduler. **Never register files as a side effect of rendering the upload form.**
