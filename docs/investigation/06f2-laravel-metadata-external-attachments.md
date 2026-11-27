# 06f2 – Suggested Laravel Architecture: EXIF/IPTC, External URLs, Custom Fields, Attachments
> **Superseded in part by `07-stack-and-decisions.md`:** media custom-field values are stored as JSON on `media` / `media_translations` rather than rows in `field_values`; `HasCustomFields` reads and writes those JSON columns.

> **No data migration (see `07-stack-and-decisions.md` §9):** legacy content is discarded; any "Data migration", "Migration:", "legacy password migration" or import steps in this file are reference only. Defaults are created by Laravel seeders.



Part of `06-media-and-settings.md`; continues `06f-laravel-media.md`. Proposal only; not built or tested.

## 1. EXIF / IPTC extraction (`MediaMetadataExtractor`)
- Type/size: `finfo` for real MIME, `getimagesize` for dimensions.
- EXIF: `exif_read_data` (needs `ext-exif`; guard with `function_exists`). `DateTimeOriginal` parsed with `Carbon::createFromFormat('Y:m:d H:i:s', …)` (legacy stored the raw string); fall back to file mtime.
- IPTC: `iptcparse($info['APP13'])`; convert text from the declared charset (`1#090`) to UTF-8 (legacy ignored this); strip control characters and cap lengths.
- Mapping in `config/media.php`, preserving the legacy table (`06b` section 2): `2#005|2#105` -> title, `2#025` -> tags, `2#116` -> `copyright`, `2#080` -> `creator`, `2#120` -> `description`, `2#092` -> `location`, `2#090` -> `city`, `2#095` -> `province_state`, `2#101` -> `country`.
- Write field values **only for fields assigned to the media type** (as legacy `_load_meta_fields()` did), in the default locale.

## 2. External URL media
- `source = external`, `url` validated with `url:http,https`; optional queued `HEAD` for MIME/size, otherwise `category` from the admin's choice (legacy dropdown).
- `Media::publicUrl()` returns `Storage::url($path)` or `$url`; `previewUrl($size)` returns a conversion for local images, the URL otherwise.
- `VideoEmbedResolver` (port of `is_video_link()` / `external_player()`, which must be read first) with allow-listed hosts and a Blade component; never echo user HTML.
- Delete skips file removal for `external`. Block private IP ranges (SSRF) on any server-side fetch.

## 3. Polymorphic custom fields for media
Reuse `04-custom-fields.md` section 8: `field_assignments(owner_type='media_type', owner_id)` and `field_values(fieldable_type='media')`. `Media` uses the `HasCustomFields` trait with `fieldOwner()` returning the media type for its `category`. Migration: each `s_types` media row -> `media_types` row; each `r_fields` (scope `types`) row for them -> an assignment. Legacy joins by name (`type_uri_name = category`), so map by that name.

## 4. Attachments (content <-> media)
```php
Schema::create('content_media', function (Blueprint $t) {
    $t->id();
    $t->foreignId('content_id')->constrained()->cascadeOnDelete();
    $t->foreignId('media_id')->constrained()->cascadeOnDelete();
    $t->unsignedInteger('position')->default(0);   // new: legacy had no ordering
    $t->json('caption')->nullable();               // new: optional {"en": "..."}
    $t->unique(['content_id', 'media_id']);
});
```
- `Content::attachments()` = `belongsToMany(Media::class)->withPivot('position','caption')->orderBy('content_media.position')`.
- UI: drag-and-drop reorder, multi-select picker with folder tree and search, bulk attach in a transaction.
- The `file` custom field becomes a media relation with a picker over all media.
- Gallery: attachments plus an optional `directory` field resolved with `Storage::files()`, paginated by `thumbs_per_page`.
- Caption falls back to the media's translated title (legacy behaviour).
- Migration: copy `r_attachments` in `a_id` order into `position`; de-duplicate `(content_id, media_id)` first.
