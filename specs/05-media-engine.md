# Spec 05 – Media Engine (Phase 5)

Depends on: `specs/00-architecture-and-stack.md`, `01-database-schema.md` (amended: `media.focal_x/focal_y`, preset-object `site_settings.image_sizes`), `02-auth-users-settings.md` (amended §3.6 / §4.1), `03-custom-fields-and-blocks.md`, `04-content-and-routing.md`.
Sources (read-only): `07-stack-and-decisions.md` (wins on conflict), `06a`, `06b`, `06b2`, `06c`, `06f`, `06f2`, `00-MASTER-PLAN.md` Phase 5, `.clinerules`.
**Out of scope:** legacy ETL / `c_media` / `r_attachments` import, legacy `media/originals` + `media/cache` path compatibility, video transcoding or poster generation, server-side fetching of external URLs (no HEAD/oEmbed), AVIF/SVG processing, image editing beyond the focal point, per-attachment captions, `sha1` duplicate detection, poster pairing (`--pair-posters`), feeds/enclosures (Phase 7), a usage index of media referenced from JSON fields/blocks, directory-merged galleries.

Implementation note: Filament is not yet installed. As in specs 03/04, class names follow `Filament\Forms\Components\*`; confirm the installed major with `composer show filament/filament` and `search-docs` (Filament 4 moves layout components to `Filament\Schemas\Components`; RichEditor extension points differ between majors). **Behaviour, not namespaces, is normative.** Intervention method names below follow Image v3 (`scaleDown`, `crop`, `cover`, `encode`); confirm with `composer show intervention/image-laravel`.

---

## 1. Scope & Resolved Decisions

### 1.1 Scope

Phase 5 delivers: (a) configurable image presets (`scale`/`crop`), focal-point cropping and an on-demand, disk-cached derivative pipeline; (b) upload, external HTTPS media, EXIF/IPTC extraction, explicit directory sync (`media:sync`) and cache clearing (`media:clear-cache`); (c) `MediaTypeResource`, `MediaResource` and the content↔media attachment relation manager; (d) inserting preset-sized images into component blocks and rich text; (e) media security rules.

### 1.2 Reconciliation of `06a`–`06f2` with `07` and specs 00–04

| # | Investigation file says | Decision here | Source |
|---|---|---|---|
| 1 | `06f` `media.site_id`, `unique(site_id, path)` | Dropped; `unique(disk, path)`. | 07 §1, spec 01 #11 |
| 2 | `06f` columns `source`, `url`, `category`, `sha1`, `captured_at`, `exif`, `poster_path` | Spec 01 columns win: `is_external`, `external_url`, `media_type_id` (replaces `category`), `mime_type`, `size_bytes`, `width`, `height`, `metadata` JSON (EXIF/IPTC **and** `captured_at`), plus new `focal_x`/`focal_y`. `sha1` and `poster_path` are **not** added: no duplicate detection, no poster pairing. | spec 01 §2.3 #11 |
| 3 | `06f2` §4 `content_media.id` + `caption` JSON | Spec 01 pivot wins: composite PK `(content_id, media_id)` + `position`; no caption. Caption/alt come from the media's own translation (legacy behaviour, `06c` §2). | spec 01 #12 |
| 4 | `c_titles` title/subtitle/keywords; CSV keywords | `media_translations` (`title`, `subtitle`, `description`, `alt_text`, `fields`). IPTC keywords are kept in `media.metadata.iptc.keywords` (media has no tags). | spec 01 #11 |
| 5 | `06f2` §3 `field_values` morph + `s_types` migration | Dropped (07 §5). Values live in `media.fields` / `media_translations.fields`; media-type fields use `field_assignments(owner_type = 'media_type')` (spec 03 §3.3). The type is resolved by MIME prefix at registration and stored in `media.media_type_id` (legacy joined by name). | 07 §5, spec 03 |
| 6 | `06a`: size = longest side, always JPEG | Presets (§3). `scale` bounds the **width** only (height proportional); `crop` yields exactly `width×height` around the focal point. Output keeps the source format (jpeg/png/webp; gif → png first frame). Never upscaled. | amended spec 01/02 |
| 7 | `06a` cache mirrors the folder tree; no invalidation | Derivatives on disk `media_cache` at `{media_id}/{handle}-{signature}.{ext}`; the signature changes with geometry/focal point; explicit flushes on preset change, focal change, delete and `media:clear-cache`. | 07 §5 |
| 8 | `cms/media/cache`, `reset_cache` mutate on GET | `media:clear-cache` command and a POST-only Filament action (confirmation, `manage-structure`). | 06f §2 |
| 9 | Scan registers files as a side effect (also when opening the upload form); never removes rows | Explicit `media:sync` command and the admin "Sync directory" action only; `--dry-run`; optional `--prune` (soft delete) with a safety abort; **rendering a form never registers files**. | 07 §5, 06f §3 |
| 10 | External media: no validation, MIME = chosen category | **HTTPS only**; host validated (no IP literals, `localhost`, userinfo, non-443 ports); media type chosen by the admin; **no server-side fetch** (no SSRF surface). Iframes only for `cms.embed_hosts` (spec 03 §4.5). | 06f2 §2 |
| 11 | Extension-only allow list incl. `js`, `swf`, `bin`, `dmg` | Allow-list by **extension AND detected MIME**; active/executable types dropped (§4.2). | 06f §1 |
| 12 | No `..` check; `0777` folders; client path trusted | `MediaPathGuard` normalises and rejects traversal; folders created by the filesystem driver with default permissions. | 06a §3 |
| 13 | `exif_imagetype($filename)` undefined-variable bug | MIME from `finfo` on the stored file; dimensions from `getimagesize`. | 06b §2 |
| 14 | EXIF `DateTimeOriginal` stored as raw string | Parsed with Carbon, stored as ISO-8601 UTC in `metadata.captured_at`. GPS is **not** stored (privacy). | 06f2 §1 |
| 15 | Deleting media leaks cached thumbnails | Delete removes derivatives; force delete also removes the original (local files only). | 06f §2 |
| 16 | Gallery merges attachments with a `directory` listing | Phase 5 renders attachments only; the `directory` field type stays available (spec 03). | spec 04 §3.8 |
| 17 | `file` field picker limited to attached media | Unchanged from spec 03 #11: picker offers all non-trashed media. | spec 03 |
| 18 | Data migration of `c_media` / `r_attachments` | None. | `.clinerules` §1 |

### 1.3 Further resolved decisions

| # | Topic | Decision |
|---|---|---|
| 1 | Disks | `media` = originals (public disk; `php artisan storage:link`); `media_cache` = derivatives. Always `Storage::disk(...)`, never raw paths. |
| 2 | Preset handles | `^[a-z][a-z0-9_]{0,29}$`; `thumb`, `small`, `medium`, `large` always exist and cannot be removed or renamed; others are admin-defined (max 20 in total). The pseudo-size `original` is always valid and means "no derivative". |
| 3 | Focal point | Fractions `0.000–1.000` of width/height, default `0.500/0.500`. Only `crop` presets use it. |
| 4 | Derivative URL | `Media::publicUrl($size)` → `/media/{id}/{size}/{filename}?v={signature}`. The file name is cosmetic and never used for filesystem access. `/media` is already a reserved root slug (spec 04 §1.3 #4). |
| 5 | Content references | Rich text stores `<cms-media id="12" size="medium"></cms-media>`; blocks store `media_id` + `size`. The preset is resolved **at render time**, so changing a preset restyles every page without re-saving content. |
| 6 | Authorization | Admins and Editors manage media (`MediaPolicy`). `MediaTypeResource`, media force-delete and the "Clear image cache" action need `manage-structure`; preset editing is on the existing `manage-settings` page. |
| 7 | Packages | None beyond spec 00 §4.4 (`intervention/image-laravel`, `stevebauman/purify`). PHP extensions: `gd` (or `imagick`) and `fileinfo`; `exif` optional, guarded with `function_exists`. |
| 8 | Execution | Everything is synchronous in Phase 5 (derivatives are lazy and bounded by presets). `media:sync` is chunked, not queued. |

### 1.4 Amendments to earlier specs (apply when implementing)

- **Spec 03 §4.2 (block table):** `hero` gains `image_size` (`Select` of presets, default `large`) and `media_embed` gains `size` (default `medium`); both validated by `Rule::in(array_keys(SiteSettings::get()->imagePresets()) + ['original'])` in `BlockType::rules()`.
- **Spec 03 §2.3 Purify profile `cms_richtext`:** allow the custom element `cms-media` with attributes `id` (digits only) and `size` (handle). The `richtext` field toolbar and the `rich_text` block gain the "Insert media" tool (§3.6), replacing "file attachments disabled until Phase 5".
- **Spec 03 §4.5:** `Media::publicUrl(?string $size = null)` is replaced by the full implementation in §3.4 (the Phase 3 minimal version is superseded).
- **Spec 04 §3.5:** register `Route::get('/media/{media}/{size}/{filename}', MediaDerivativeController::class)->name('media.derivative')` **before** the catch-all.
- **Spec 04 §3.11:** richtext custom fields are converted to `HtmlString` through `RichtextMediaResolver::resolve($html, $locale)`; `<x-content-blocks>` applies it to `rich_text.body`.
- **Spec 04 §3.8/§3.9/§3.13:** gallery thumbnails use `publicUrl('thumb')`; the media viewer uses `publicUrl('large')` for images and links the original.
- **Spec 02 `Settings\UpdateSiteSettings`:** normalises `image_sizes` (repeater list ↔ keyed object) and calls `ClearMediaCache::all()` after commit when the normalised presets changed.

---

## 2. Database Schema & Eloquent Models

### 2.1 Migrations

**No new tables.** Schema changes are limited to spec 01 migration #11 (`media.focal_x`, `media.focal_y`: `decimal(4,3)` NOT NULL default `0.500`, edited in the existing migration) and the preset-object shape of `site_settings.image_sizes` (JSON; no DDL change). `media`, `media_translations`, `media_types`, `content_media`, `fields`, `field_assignments` are used exactly as in spec 01 §2.3. The morph map (`media`, `media_type`) is unchanged.

### 2.2 Config and disks

`config/media.php` (new):

```php
return [
    'disk' => 'media',
    'cache_disk' => 'media_cache',
    'max_kb' => 20480,                       // effective cap = min(this, PHP upload_max_filesize / post_max_size)
    'allowed' => [                           // extension => allowed detected MIME types
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'mp3' => ['audio/mpeg'], 'ogg' => ['audio/ogg', 'application/ogg'], 'wav' => ['audio/wav', 'audio/x-wav'],
        'mp4' => ['video/mp4'], 'webm' => ['video/webm'],
        'pdf' => ['application/pdf'], 'txt' => ['text/plain'], 'csv' => ['text/csv', 'text/plain'],
        'zip' => ['application/zip'],
    ],
    'raster_images' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
    'ignore' => ['.*', 'Thumbs.db', '*.tmp'],   // media:sync globs
    'max_pixels' => 40_000_000,                 // refuse to decode larger images (decompression bombs)
    'jpeg_quality' => 82, 'webp_quality' => 80,
    'iptc_map' => [                              // IPTC tag => destination
        '2#005' => 'title', '2#105' => 'title', '2#025' => 'keywords',
        '2#116' => 'copyright', '2#080' => 'creator', '2#120' => 'description',
        '2#092' => 'location', '2#090' => 'city', '2#095' => 'province_state', '2#101' => 'country',
    ],
];
```

`config/filesystems.php`: `media` (local, `storage_path('app/public/media')`, `url` = `/storage/media`, public visibility) and `media_cache` (local, `storage_path('app/media-cache')`, **not** web-served directly: derivatives are streamed by `MediaDerivativeController`, which keeps the cache outside the web root and makes invalidation atomic). `svg`, `html`, `js`, `php`, `swf`, `bin`, `dmg`, `exe` are never in `allowed`.

### 2.3 Models (additions to spec 01 §2.5 / spec 03 §2.3)

| Model | Additions |
|---|---|
| `Media` | casts `focal_x`/`focal_y` `decimal:3` (exposed as floats), `metadata` array; `scopeImages()`, `scopeInDirectory(string)`; `isImage()` (`mime_type` in `config('media.raster_images')`); `filename()`; `title(?string $locale)` (translation → default locale → filename); `altText(?string $locale)`; `publicUrl(?string $size = null): ?string` (§3.4); `originalUrl(): ?string`; `translation(string $locale): ?MediaTranslation`; `customFieldOwnerType()` = `media_type`, `customFieldOwnerId()` = `media_type_id`; `booted()`: soft/force deleting call `ClearMediaCache::forMedia()`; `saved` calls it when `focal_x`/`focal_y`/`path` changed (§3.3). |
| `MediaType` | `static forMime(string $mime): ?self` (cached; matches `mime_prefix` against the first MIME segment). |
| `SiteSettings` | `imagePresets(): array<string, ImagePreset>`; `preset(string $handle): ?ImagePreset` (spec 02 §2.3). |
| `Content` | `media()` ordered by `content_media.position` (spec 01); `publishedMedia()` = `media()->where('media.is_published', true)`. |

Value object `App\Support\Media\ImagePreset` (`final readonly`): `handle`, `mode` (`PresetMode` enum `Scale`|`Crop`), `width`, `?height`; `fromArray(string $handle, array $data)` throws `InvalidArgumentException` on an invalid shape; `signature(): string` = first 8 hex chars of `sha1("{$mode}:{$width}:{$height}")`.

### 2.4 Factories

`MediaFactory` states `image(int $w = 800, int $h = 600)` (writes a generated PNG to the faked `media` disk), `external(string $url)`, `unpublished()`, `withFocal(float $x, float $y)`, `ofType(string $handle)`; `MediaTranslationFactory` (`title`, `alt_text`). No new indexes.

---

## 3. Admin (Filament) & Public (Blade) Flows

### 3.1 Configurable presets (`ManageSiteSettings`, Media tab)

Stored in `site_settings.image_sizes` as the keyed object `{"handle": {"mode": "scale|crop", "width": int, "height": int|null}}`; seeded: `thumb` crop 120×120, `small` scale 255, `medium` scale 480, `large` scale 795.

The Media tab of `ManageSiteSettings` (spec 02 §3.6) replaces the four numeric inputs with `Repeater::make('image_sizes')` (**list** state while editing; `UpdateSiteSettings` converts list ↔ keyed object) with `->reorderable(false)->minItems(4)->maxItems(20)->addActionLabel(__('cms.media.add_preset'))`:

| Item input | Component | Behaviour |
|---|---|---|
| `handle` | `TextInput` | `required\|regex:/^[a-z][a-z0-9_]{0,29}$/`; unique across items (`->distinct()` + server check); **disabled and not removable** for `thumb`, `small`, `medium`, `large` |
| `mode` | `Select` (`scale` = "Scale proportionally to width", `crop` = "Crop to exact size around the focal point") | `required\|in:scale,crop`; `->live()` |
| `width` | numeric `TextInput` | `required\|integer\|min:16\|max:4096` |
| `height` | numeric `TextInput` | visible and `required\|integer\|min:16\|max:4096` only when `mode = crop`; hidden and stored `null` when `scale` |

`KeyValue` is acceptable only for a read-only summary; the Repeater is normative because each preset has three typed values. Helper text: "Presets never upscale. Crop presets use each image's focal point."

**Cache flush on change:** `UpdateSiteSettings` compares the normalised old and new `image_sizes`; when they differ it calls `ClearMediaCache::all()` after the transaction commits. Because derivative file names embed the preset signature, stale files are also unreachable by URL (a changed preset yields a new signature); the flush reclaims disk space. Removing a custom preset that is still referenced by a block/richtext does not break rendering: an unknown handle falls back to `original` (§3.5) and the page keeps rendering.

### 3.2 Alpine.js focal-point picker (`MediaResource` edit form)

Form component `App\Filament\Forms\Components\FocalPointPicker` (custom `Field`, Blade view `filament.forms.components.focal-point-picker`), bound to the state paths `focal_x` and `focal_y`; shown only when `$record->isImage()`.

- Renders a preview (`publicUrl('medium')` when `medium` is a scale preset, else `originalUrl()`) inside `x-data="focalPicker({ x: $wire.entangle('data.focal_x'), y: $wire.entangle('data.focal_y') })"`.
- **Click-to-set:** `@click` on the image computes `x = clamp((event.clientX - rect.left) / rect.width, 0, 1)` and `y` likewise from `getBoundingClientRect()`, rounds to 3 decimals and assigns the entangled state. A crosshair marker is positioned with `:style="{ left: x*100 + '%', top: y*100 + '%' }"`.
- **Keyboard/a11y:** `tabindex="0"`; arrow keys move by 0.01 (shift: 0.1); `aria-valuetext="x 50%, y 50%"`; two numeric inputs (0–1, step 0.001) mirror the state for precision; a "Reset to centre" button sets `0.5/0.5`.
- **Live preview:** below the image, every **crop** preset is shown as a CSS-only approximation (`object-fit: cover; object-position: {x*100}% {y*100}%` at the preset aspect ratio). The real derivative is produced server-side (§3.3).
- Only numeric state is used in Alpine expressions; the image URL is output through `{{ }}` in an attribute.
- Server validation (in `UpdateMedia`): `focal_x`, `focal_y` `required|numeric|between:0,1`, rounded to 3 decimals; out-of-range values are rejected, never silently clamped.
- **Flush on change:** when either value changes, `UpdateMedia` calls `ClearMediaCache::forMedia($media)` (deletes that media's derivatives only). The derivative signature also includes the focal point (§3.3), so a stale browser/CDN copy is bypassed by the new `?v=`.

### 3.3 `ImageDerivativeService` (scale vs crop math)

`App\Services\Media\ImageDerivativeService` (constructor-injected `ImageManager` from `intervention/image-laravel`, `FilesystemManager`, `SiteSettings` accessor). Two layers: a **pure planner** (unit-testable without GD) and a thin renderer.

```php
final readonly class DerivativePlan
{
    public function __construct(
        public int $cropX, public int $cropY, public int $cropW, public int $cropH,   // source window
        public int $outW, public int $outH,                                           // output size
        public bool $passthrough,                                                     // true => serve the original unchanged
    ) {}
}

public function plan(int $srcW, int $srcH, ImagePreset $preset, float $focalX = 0.5, float $focalY = 0.5): DerivativePlan;
public function signature(Media $media, ImagePreset $preset): string;                  // 8 hex chars
public function path(Media $media, ImagePreset $preset): string;                        // "{id}/{handle}-{signature}.{ext}" on media_cache
public function ensure(Media $media, ImagePreset $preset): string;                      // generates when missing, returns the cache path
public function flushMedia(Media $media): int;                                          // deletes "{id}/" on media_cache, returns files removed
public function flushAll(): int;
```

**Scale mode (`scaleDown`, proportional, width-bounded, never upscales):**

1. `srcW <= preset.width` ⇒ `passthrough = true` (output = original dimensions, no re-encode).
2. Otherwise `outW = preset.width`, `outH = max(1, round(srcH × preset.width / srcW))`; the source window is the whole image (`0,0,srcW,srcH`). Height is never constrained, so a very tall image yields a tall derivative.

**Crop mode (cover around the focal point, clamped, never upscales):**

1. Target `tw × th = preset.width × preset.height`; aspect `r = tw / th`.
2. **No upscaling:** `k = min(1, srcW / tw, srcH / th)`; `outW = max(1, floor(tw × k))`, `outH = max(1, floor(th × k))`. A source smaller than the target yields a smaller image of the same aspect, never an enlargement.
3. **Largest source window with aspect `r`:** if `srcW / srcH > r` then `cropH = srcH`, `cropW = round(srcH × r)`; else `cropW = srcW`, `cropH = round(srcW / r)` (each clamped to `1..src`).
4. **Centre the window on the focal point, then clamp inside the image:** `cx = focalX × srcW`, `cy = focalY × srcH`; `cropX = clamp(round(cx − cropW/2), 0, srcW − cropW)`, `cropY = clamp(round(cy − cropH/2), 0, srcH − cropH)`.
5. Render: crop `(cropW, cropH)` at `(cropX, cropY)`, then resize to `outW × outH`.

Worked examples (used verbatim as unit-test datasets):

| Source | Preset | Focal | Result |
|---|---|---|---|
| 1000×500 | `thumb` crop 120×120 | 0.5, 0.5 | window 500×500 at (250, 0) → 120×120 |
| 1000×500 | `thumb` crop 120×120 | 0.9, 0.5 | window 500×500 at (**500**, 0) (clamped: 900−250 = 650 > 500) → 120×120 |
| 1000×500 | `thumb` crop 120×120 | 0.1, 0.5 | window 500×500 at (**0**, 0) (clamped: 100−250 < 0) |
| 800×600 | crop 400×200 (r = 2) | 0.5, 0.25 | window 800×400 at (0, **0**) (150−200 < 0 → 0) → 400×200 |
| 800×600 | crop 400×200 | 0.5, 1.0 | window 800×400 at (0, **200**) (600−200 = 400 > 200) → 400×200 |
| 100×100 | crop 120×120 | any | `k = 100/120`; window 100×100 at (0, 0) → output **100×100** (no upscale) |
| 1000×500 | `medium` scale 480 | — | 480×240 |
| 300×200 | `medium` scale 480 | — | passthrough (300×200) |
| 600×3000 | scale 480 | — | 480×2400 |

**Rendering rules:** only `config('media.raster_images')` are processed; sources over `config('media.max_pixels')` throw `UnprocessableImageException` (controller → 404, never a 500 stack trace). Output format follows the source (`image/jpeg` → `jpg` at `jpeg_quality`, `png` → `png`, `webp` → `webp` at `webp_quality`; animated `gif` → `png` first frame). EXIF orientation is applied before planning (the planner receives **post-orientation** dimensions; `media.width/height` store post-orientation dimensions). Metadata is stripped from derivatives (no GPS leakage).

**Signature** = first 8 hex of `sha1("{preset.signature()}|{focalX:.3f}|{focalY:.3f}|{size_bytes}|{width}x{height}")`; the focal part is included for crop presets only. Changing a preset's mode/width/height, a crop preset's focal point, or replacing the file yields a new cache path; unchanged inputs reuse the cached file.

**Generation is race-safe:** `Cache::lock("media-derivative:{id}:{handle}", 10)`; render to `{path}.tmp-{uuid}` then `move`; a request that loses the lock waits, then reads the finished file.

### 3.4 `Media::publicUrl()` and `MediaDerivativeController`

```php
public function publicUrl(?string $size = null): ?string
```

| Case | Result |
|---|---|
| `$size` null or `'original'` | local: `Storage::disk($disk)->url($path)`; external: `external_url` |
| external media (any size) | `external_url` (no derivative; never proxied) |
| local non-raster (pdf, audio, video, text) | original URL |
| local raster + preset handle | `route('media.derivative', [id, size, filename]) . '?v=' . signature` |
| local raster + **unknown** handle | original URL (and `Log::notice`) |

`MediaDerivativeController::__invoke(Media $media, string $size, string $filename)` (`GET`/`HEAD`, no auth, `throttle:media-derivatives` 120/min/IP):

1. Route binding excludes trashed media; `is_published = false` ⇒ 404 unless the user passes `canAccessPanel()`; external ⇒ 404.
2. `$size` must match `^[a-z][a-z0-9_]{0,29}$` and be a current preset handle or `original` (`original` ⇒ 302 to the original URL); otherwise 404. `$filename` is **ignored** for lookup (cosmetic).
3. Non-raster ⇒ 404. `ImageDerivativeService::ensure()`; a `passthrough` plan streams the original from the `media` disk.
4. Headers: `Content-Type` from the derivative's detected format, `X-Content-Type-Options: nosniff`, `Content-Disposition: inline`, `ETag` = signature, `Cache-Control: public, max-age=31536000, immutable` **only** when the request `?v` equals the current signature, otherwise `public, max-age=300`.
5. The file path is built only from `media->id`, the validated handle and the server-computed signature — **no request-supplied path segment reaches the filesystem**.

---

### 3.5 Inserting sized images into component blocks (`ContentBlocksBuilder`)

`BlockType::filamentBlock()` (spec 03 §4.2) is extended for the two image-bearing blocks:

| Block | New `data` key | Component | Rules |
|---|---|---|---|
| `hero` | `image_size` | `Select` of presets (`options` from `SiteSettings::get()->imagePresets()`, label `"{handle} — scale 480" / "crop 120×120"`), default `large`; visible when `image_id` is set | `nullable\|in:{handles},original` |
| `media_embed` | `size` | same `Select`, default `medium`; visible when `source = media` | `nullable\|in:{handles},original` |

- The `Select` options are built **dynamically at render time of the form** (`->options(fn () => ImagePresetOptions::all())`), so admin-defined presets appear without a code change. `ImagePresetOptions::all()` returns `handle => label` from the cached site settings.
- The media pickers (`image_id`, `media_id`) are searchable `Select`s over published, non-trashed images (`Media::images()`), showing a `thumb` preview in each option label; server rules remain `exists:media,id` (non-trashed).
- Stored shape (spec 03 §4.3): `{"type":"hero","data":{"heading":"…","image_id":12,"image_size":"large"}}`, `{"type":"media_embed","data":{"source":"media","media_id":12,"size":"medium","caption":"…"}}`. A missing size is read as `large` (hero) / `medium` (embed) by the views.
- **Render:** `hero.blade.php` and `media_embed.blade.php` call `$media->publicUrl($data['image_size'] ?? 'large')`, emit `width`/`height` attributes from the resolved plan (`MediaDimensions::for($media, $size)`) to avoid layout shift, `loading="lazy"` (hero: `eager`), and `alt="{{ $media->altText($locale) }}"`; unknown sizes degrade to the original URL. Soft-deleted/unpublished media: the image is omitted and the block still renders (spec 03 §5.2).
- `SaveContentBlocks` re-validates `image_size`/`size` against the **current** preset handles (a stale handle fails validation, "unknown image size"), but render-time resolution tolerates handles removed later.

### 3.6 Inserting sized images into rich text (`RichEditor` + `<cms-media>`)

Applies to every `richtext` custom field (spec 03 §3.5) and to the `rich_text` block.

**Editor side (`App\Filament\Support\RichEditorMediaTool`):** adds a toolbar button "Insert media" to those `RichEditor` instances (extension mechanism per installed Filament major; confirm with `search-docs`). Clicking it opens a Filament action modal with:

| Input | Component | Notes |
|---|---|---|
| `media_id` | **Media Library picker**: searchable `Select` over `Media::images()` (published, non-trashed, `getSearchResultsUsing` on title/filename/directory; option label shows a `thumb` preview) with a `directory` filter `Select` | `required\|integer\|exists:media,id` (non-trashed, image) |
| `size` | `Select` of presets via `ImagePresetOptions::all()` + `original`, default `medium`; each option shows the resulting dimensions where known | `required\|in:{handles},original` |
| `align` | `Select` `none\|left\|center\|right` (optional) | `in:none,left,center,right`, default `none` |
| `caption` | `Toggle` "Show caption" | when on, the media's translated `title`/`description` is rendered in a `<figcaption>` |

On submit the action inserts at the cursor **one inline-level custom element**:

```html
<cms-media id="12" size="medium" align="center" caption="1"></cms-media>
```

The editor renders it as a non-editable chip/preview (the editor's own node view shows `publicUrl($size)`); it can be re-opened to change `size`/`align`. The element contains **no URL, no alt text and no file name**, so content never goes stale when a file, preset or translation changes.

**Save side:** the Purify profile `cms_richtext` allows `cms-media` with attributes `id` (`/^[0-9]{1,18}$/`), `size` (`/^[a-z][a-z0-9_]{0,29}$/` or `original`), `align` (enum), `caption` (`1`) and **drops every other attribute** (no `style`, `class`, `onclick`, `src`). Elements with a non-numeric `id` are removed. `SaveCustomFieldValues` / `SaveContentBlocks` need no further change (purify already runs, spec 03 §3.7 step 5, §4.4).

**Render side (`App\Services\Media\RichtextMediaResolver::resolve(string $html, string $locale): HtmlString`):**

1. Find all `<cms-media>` via `DOMDocument` (HTML fragment, `libxml_use_internal_errors`, no network/entity loading) — never regex on the HTML string.
2. Collect distinct ids, load them with **one** query (`Media::query()->whereIn('id', $ids)->where('is_published', true)->with('translations')`), constrained to images for sized output.
3. Replace each element with `<img>` or `<figure>` markup built from escaped values only:
   - local raster: `<img src="{{ publicUrl($size) }}" width="…" height="…" alt="{{ altText($locale) }}" loading="lazy" decoding="async">`;
   - non-raster or external media: a link `<a href="{originalUrl}">{title}</a>` (external is `https` only, `rel="noopener noreferrer"`);
   - with `caption = 1` or a non-`none` alignment the `<img>` is wrapped in `<figure class="cms-media cms-media--{align}"><img …><figcaption>{title}</figcaption></figure>` (`{title}` = translated title with default-locale fallback, escaped).
4. **Localised:** alt text and caption come from `media_translations` for the **page locale**, falling back to the default locale, then the file name (alt may be empty only for `alt_text = ''` explicitly set, to support decorative images).
5. Unknown/unpublished/trashed ids or a failed derivative: the element is replaced with an empty string (no broken image, no exception, one `Log::warning('Unresolved cms-media', …)`). An unknown size handle falls back to the original URL.
6. The result is wrapped in `HtmlString` only **after** this pipeline (input was purified on save; output attribute values are escaped here).

`PageViewModelFactory` (spec 04 §3.11) and `<x-content-blocks>` call the resolver for richtext fields and `rich_text` blocks; no other code interprets `<cms-media>`. Because resolution is at render time the page's media queries are bounded (one extra query per rich text value, asserted in tests).

---

### 3.7 Admin resources

#### 3.7.1 `MediaTypeResource` (Admin only, group "Structure")

`app/Filament/Resources/MediaTypeResource.php`; `canAccess()` = `Gate::allows('manage-structure')` (403 for Editors, hidden from navigation). Pages list/create/edit. No bulk delete.

- **Table:** `label` (admin locale, fallback default), `handle`, `mime_prefix`, `media_count`, `field_assignments_count`.
- **Form:** `handle` (`required|max:50|regex:/^[a-z][a-z0-9_]*$/|unique:media_types,handle`; disabled on edit), `label` locale tabs (default locale required, max 255), `mime_prefix` (`required|max:50|regex:/^[a-z]+$/`, e.g. `image`).
- **Relation manager:** the shared `FieldAssignmentsRelationManager` (spec 03 §3.3, `$relationship = 'fieldAssignments'`, owner `media_type`), edit page only. Fields assigned here drive the `MediaResource` custom-field inputs and EXIF/IPTC mapping targets (§4.3).
- **Delete:** `DeleteMediaType` blocked while media reference it (`MediaTypeInUseException`; FK is `nullOnDelete`, so the Action checks first to avoid silently un-typing media). Seeded types (`image`, `audio`, `video`, `text`, `application`) can be edited but not deleted.
- All Actions call `Gate::authorize('manage-structure')`.

#### 3.7.2 `MediaResource` (Admin and Editor, group "Content")

`app/Filament/Resources/MediaResource.php`, model `Media`, `MediaPolicy` (`viewAny/view/create/update/delete/restore/reorder` ⇒ Admin and Editor; `forceDelete` and "Clear image cache" ⇒ `manage-structure`). Pages `ListMedia`, `CreateMedia` (upload), `CreateExternalMedia` (second create page), `EditMedia`.

**Table** (default sort `created_at desc`): `ImageColumn` thumbnail (`publicUrl('thumb')`; icon by media type for non-images), `title` (default-locale translation, else filename; searchable), `filename`/`directory` (searchable), type badge, `mime_type`, `size_bytes` (human), `width×height`, `is_external` icon, `is_published` toggle, `updated_at`.

**Filters:**

| Filter | Behaviour |
|---|---|
| `directory` | `SelectFilter` over `Media::query()->distinct()->orderBy('directory')->pluck('directory')` (root shown as "/"); exact match on `directory`; an "include subdirectories" toggle uses `directory = ? OR directory LIKE ?` with the value **escaped for LIKE** and bound |
| `media_type_id` | `SelectFilter` |
| `is_external`, `is_published` | `TernaryFilter` |
| Missing translation | `Filter` "Missing translation in {locale}" |
| `TrashedFilter` | with restore / force delete |

Search runs on `media_translations.title` and `media.path` with bound parameters (no raw SQL concatenation).

**Row actions:** Edit, View original (new tab), Delete (soft), Restore, Force delete (`manage-structure`), "Regenerate derivatives" (→ `ClearMediaCache::forMedia()`).

**Bulk actions:** **Delete** (calls `DeleteMedia` per row; rows still attached to content are listed in the confirmation with their attachment count; blocked rows are reported in a notification, never silently skipped), publish / unpublish. Moving files between directories is out of scope.

**Header actions (list page):**

| Action | Behaviour |
|---|---|
| "Upload" / "Add external media" | → `CreateMedia` / `CreateExternalMedia` |
| **"Sync directory"** | modal: optional `path` (`Select` of existing directories, default all), `Toggle` "Preview only (dry run)" default **on**, `Toggle` "Remove records whose file is gone" (off by default). Calls `SyncMediaDirectory` with the same options as `media:sync`; the result modal lists `created / skipped / pruned / failed` counts and up to 50 paths. Needs `MediaPolicy::create`; prune additionally needs `manage-structure` |
| "Clear image cache" | `requiresConfirmation()`; state change via Livewire POST only; `manage-structure`; calls `ClearMediaCache::all()` |

**Upload form (`CreateMedia`):**

| Input | Component | Rules |
|---|---|---|
| `file` | `FileUpload`, `->multiple()` up to 20, `->maxSize(config('media.max_kb'))`, `->acceptedFileTypes()` derived from `config('media.allowed')` (UX only). The Livewire temporary file is **not** the final storage: `UploadMedia` validates it and moves it | server-side: §4.2 |
| `directory` | `Select` of existing directories + "Create new…" | `nullable\|max:500`, normalised by `MediaPathGuard` |
| `new_directory` | `TextInput` (visible when "Create new…") | `nullable\|max:200\|regex:/^[A-Za-z0-9._\- \/]+$/`; no `..`, no leading `/` |
| `is_published` | `Toggle`, default on | boolean |

After a single upload the user lands on `EditMedia`; after several, back to the list with a summary notification.

**External form (`CreateExternalMedia`):** `external_url` (`required|max:2048` + `HttpsMediaUrl`: scheme `https` only, no userinfo, host not an IP literal or `localhost`/`*.local`, port empty or 443), `media_type_id` (`Select`, required), `mime_type` (optional `Select` of common MIME types for the chosen type; default `{mime_prefix}/external`), `title` (default-locale translation, required), `is_published`. **No network request is made** when saving (no reachability check, no download, no SSRF surface).

**Edit form (`EditMedia`):**

| Section | Content |
|---|---|
| Preview | local image: `publicUrl('large')`; external image: `<img src>` (https only) in a constrained box; local video/audio: native `<video>`/`<audio controls>`; external video on an `embed_hosts` host: sandboxed iframe (spec 03 §4.5), otherwise a link |
| File (read-only) | filename, directory, mime, size, dimensions, `metadata.captured_at`, `uploaded_by`; `external_url` editable for external media only (same `HttpsMediaUrl` rule) |
| Focal point | `FocalPointPicker` (§3.2), local raster images only |
| Settings | `media_type_id` (`Select`; changing it re-evaluates assigned custom fields and warns that values of unassigned fields remain as inert orphans), `is_published` |
| Translations | locale `Tabs` over **active languages** (native names via `symfony/intl`): `title`, `subtitle` (max 255), `description` (max 2000), `alt_text` (max 255) + `CustomFieldSchemaBuilder::translatable('media_type', $typeId, $locale, "translations.$locale.fields")`. Default-locale `title` is required; a non-default locale with all inputs empty creates no row |
| Custom fields | `CustomFieldSchemaBuilder::neutral('media_type', $typeId, 'fields')` (spec 03 §3.5) |
| Metadata | read-only definition list of `metadata.exif` / `metadata.iptc` (escaped on output) and a "Re-extract metadata" button (→ `ExtractMediaMetadata`, local files only) |
| Usage | read-only list of contents the media is attached to, linking to their edit pages |

`EditMedia::handleRecordUpdate()` calls `UpdateMedia` (§4.1).

#### 3.7.3 `ContentMediaRelationManager` (on `ContentResource`, spec 04 §3.3)

`app/Filament/Resources/ContentResource/RelationManagers/ContentMediaRelationManager.php`, relationship `media`, shown on the content edit page (Admin and Editor; `ContentPolicy::update`).

- **Table:** thumbnail, title, type badge, `is_published` icon; `->reorderable('position')` (pivot column), `->defaultSort('position')`.
- **Attach** (`AttachAction`): `->multiple()`, searchable over non-trashed media **not yet attached** (the composite PK forbids duplicates; the picker excludes attached ids and `AttachMediaToContent` re-checks); new rows are appended at `max(position)+1` in selection order inside one transaction. A directory `Select` pre-filters the picker.
- **Reorder:** drag-and-drop calls `ReorderContentMedia`: renumbers **all** pivot rows of the content `1..n` in the given order (ids not attached to the content are ignored; ties by `media_id`), one transaction.
- **Detach / bulk detach:** removes pivot rows only (never the media itself), after a confirmation.
- Public effect: `Content::media()` order drives galleries and the media viewer's prev/next (spec 04 §3.8–3.9). Soft-deleted media drop out of the relation (default scope) but keep their pivot row, so a restore re-attaches them at the old position.

### 3.8 Public (Blade)

- `GET /media/{media}/{size}/{filename}` → `MediaDerivativeController` (§3.4), registered before the catch-all (spec 04 §3.5).
- Gallery and media-viewer views (spec 04 §3.13) use `publicUrl('thumb')` and `publicUrl('large')`; the viewer's "original" link uses `originalUrl()`.
- `resources/views/components/media/image.blade.php` (`<x-media.image :media="$m" size="medium" :locale="$vm->site->locale" />`) is the single image-markup component (dimensions, `alt`, lazy loading, escaped attributes); blocks and the attachments partial use it. `RichtextMediaResolver` produces equivalent markup server-side.
- **Embeds** follow spec 03 §4.5: an `https` external URL on `cms.embed_hosts` renders the sandboxed iframe, everything else a plain link with `rel="noopener noreferrer"`.
- No Form Requests (admin validation lives in Filament forms and Actions, spec 00 §3.2); the derivative route needs none.

---

## 4. Business Rules, Actions & Seeders

### 4.1 Actions (`app/Actions/Media/<Verb><Noun>.php`, one public `handle()`, `Gate::authorize` for the actor, `DB::transaction` for multi-table work)

| Action | `handle()` | Behaviour |
|---|---|---|
| `UploadMedia` | `(User $actor, UploadedFile $file, ?string $directory = null, ?string $newDirectory = null, bool $isPublished = true): Media` | `Gate::authorize('create', Media::class)`; validates (§4.2); `MediaPathGuard::directory()`; sanitised unique file name (slug + `-2`, `-3` on clash, never the client name); `Storage::disk('media')->putFileAs`; MIME via `finfo` on the stored file; `MediaType::forMime()`; dimensions (post-orientation); creates `Media` (`uploaded_by`, `is_external = false`, focal `0.5/0.5`) and a default-locale `MediaTranslation` (title from IPTC, else file stem); runs `ExtractMediaMetadata`; on any failure after storing, deletes the stored file (no orphans). |
| `CreateExternalMedia` | `(User $actor, array $data): Media` | `Gate::authorize('create', Media::class)`; validates `HttpsMediaUrl`, type, title; `is_external = true`, `path = NULL`, `directory = ''`, `external_url`, `mime_type`; default-locale translation; **no network I/O**. |
| `UpdateMedia` | `(User $actor, Media $media, array $data): Media` | `Gate::authorize('update', $media)`; updates `media_type_id`, `is_published`, `external_url` (external only), `focal_x/focal_y` (local raster only, `between:0,1`, rounded to 3 decimals), per-locale translations (`updateOrCreate`; all-empty non-default rows are not created; default-locale `title` required), custom fields via `SaveCustomFieldValues` (spec 03 §3.7); calls `ClearMediaCache::forMedia()` when a focal value changed. One transaction; a `ValidationException` aborts everything. |
| `DeleteMedia` | `(User $actor, Media $media, bool $force = false): void` | soft delete: `Gate::authorize('delete')`, derivatives removed, pivot rows kept. Force: `Gate::authorize('forceDelete')` (`manage-structure`); removes pivot rows and derivatives, then the original file **only if** `! is_external` and no other row shares `(disk, path)`; file removal after the DB commit. Media referenced from custom-field values or blocks are not rewritten (they resolve to nothing, spec 03 §5.2). |
| `SyncMediaDirectory` | `(?User $actor, ?string $path = null, bool $dryRun = false, bool $prune = false, int $chunk = 200): MediaSyncResult` | §4.4. |
| `ExtractMediaMetadata` | `(Media $media, bool $persist = true): MediaMetadata` | §4.3. |
| `AttachMediaToContent` | `(User $actor, Content $content, array $mediaIds): int` | `Gate::authorize('update', $content)`; inserts only missing, existing, non-trashed ids at `max(position)+1…`; returns the number attached. |
| `DetachMediaFromContent` | `(User $actor, Content $content, array $mediaIds): int` | removes pivot rows; renumbers the remaining `1..n`. |
| `ReorderContentMedia` | `(User $actor, Content $content, array $orderedIds): void` | §3.7.3. |
| `ClearMediaCache` | `all(): int`, `forMedia(Media $m): int`, `forPreset(string $handle): int` | delegates to `ImageDerivativeService::flush*`; callers (`media:clear-cache`, the admin action, `UpdateSiteSettings`, `UpdateMedia`) authorize. |
| `DeleteMediaType` | `(MediaType $type): void` | `manage-structure`; blocked while media exist. |

Exceptions (`App\Exceptions`, extend `DomainException`, shown as Filament notifications): `UnsupportedMediaException`, `UnsafeMediaPathException`, `UnprocessableImageException`, `MediaTypeInUseException`.

### 4.2 Security rules (upload, paths, external URLs)

**MIME/extension allow-list (`MediaUploadValidator`, enforced in `UploadMedia` and `SyncMediaDirectory`, never only in the form):**

1. Extension = last segment of the **sanitised** name, lower-cased; must be a key of `config('media.allowed')`. Double extensions (`a.php.jpg`) are reduced to a slug-safe single extension (`a-php.jpg`) so no interpreter-relevant extension survives in the stored name.
2. Detected MIME (`finfo` with `FILEINFO_MIME_TYPE` on the file **content**, never the client-supplied `Content-Type`) must be in the extension's allowed list; a mismatch ⇒ `UnsupportedMediaException` and nothing is stored.
3. Raster images are additionally decoded (`getimagesize`): dimension product ≤ `config('media.max_pixels')`; unreadable images are rejected.
4. Size ≤ `min(config('media.max_kb'), PHP limits)` KB; empty files rejected.
5. Never allowed: `svg`, `html`, `htm`, `js`, `mjs`, `php*`, `phtml`, `phar`, `swf`, `exe`, `bin`, `dmg`, `sh`, `bat`. Files are stored with default (non-executable) permissions; the README documents that the `media` disk directory must not be configured for script execution.
6. The app never echoes uploaded file content inline except through the derivative controller (`nosniff`, fixed image content types).

**Path traversal prevention (`MediaPathGuard`):**

- `directory(?string $dir, ?string $new): string` concatenates, replaces `\` with `/`, collapses repeated `/`, trims leading/trailing `/`, and rejects (⇒ `UnsafeMediaPathException`) any segment equal to `.` or `..`, any NUL/control character, a segment starting with `.`, any character outside `[A-Za-z0-9._\- ]` per segment (spaces become `-` on storage), a path over 500 characters, or an absolute/Windows-drive path (`C:`).
- `file(string $relativePath): string`: after normalisation the resolved path must stay inside the disk root (`realpath` prefix comparison); symlinks leaving the root are skipped by `media:sync` and rejected here.
- Client file names are **never** used for storage; the derivative route's `{filename}` is never used for lookups (§3.4); `media.path` is only written by Actions after passing the guard (spec 01 §4.1: no `..`).
- Directory filters/pickers only offer values that already exist in `media.directory`.

**HTTPS embed validation (`HttpsMediaUrl` rule + render-time re-check):**

- Saved external URLs must satisfy: `parse_url` succeeds; scheme exactly `https`; host present, lower-cased, not an IPv4/IPv6 literal, not `localhost` or ending in `.local`/`.internal`; no `user:pass@`; port empty or 443; length ≤ 2048; no control characters or spaces. `http:`, `javascript:`, `data:`, `ftp:`, `file:` are rejected.
- Rendering re-checks the stored URL with the same rule (data may predate a rule change); a failing URL renders nothing (image) or plain text (link). Iframes are produced only for hosts in `config('cms.embed_hosts')` with the spec 03 §4.5 sandbox attributes. The server **never fetches** an external URL (no SSRF), never proxies or downloads it.
- External images use `<img src>` with `referrerpolicy="strict-origin-when-cross-origin"` only.

**Authorization & output:** every Action calls `Gate::authorize`; admin routes inherit Filament's auth; Blade escapes titles, alt text, captions and URLs (`{{ }}`); `<cms-media>` output is built from escaped values after the purify step; EXIF/IPTC strings are stripped of control characters, converted to UTF-8, length-capped (1000) and always escaped on display.

### 4.3 EXIF / IPTC extraction (`ExtractMediaMetadata`, `MediaMetadataExtractor`)

Local files only (external media: no-op returning an empty result). Reads from the stored file, never from a request path.

1. **Type/size:** `finfo` MIME; `getimagesize` width/height; EXIF orientation is applied to the stored `width`/`height` (swap on orientations 5–8).
2. **EXIF** (only when `function_exists('exif_read_data')` and MIME is `image/jpeg`; wrapped in try/catch, failure ⇒ empty): a **whitelist** (`Make`, `Model`, `LensModel`, `ExposureTime`, `FNumber`, `ISOSpeedRatings`, `FocalLength`, `DateTimeOriginal`, `Orientation`, `Software`, `Artist`, `Copyright`) is stored under `metadata.exif`. GPS tags are never stored.
3. **Captured date:** `Carbon::createFromFormat('Y:m:d H:i:s', DateTimeOriginal, site timezone)` converted to UTC ⇒ `metadata.captured_at` (ISO-8601); unparsable or zero dates (`0000:00:00 00:00:00`) fall back to file mtime; never throws.
4. **IPTC** (`iptcparse($info['APP13'])`): charset from `1#090` (`\x1B%G` ⇒ UTF-8, else ISO-8859-1) converted to UTF-8; control characters stripped; values capped at 1000 characters; stored under `metadata.iptc` using the destination names of `config('media.iptc_map')` (`title`, `keywords` (sorted unique list), `copyright`, `creator`, `description`, `location`, `city`, `province_state`, `country`).
5. **Mapping into the model (`persist = true`):**
   - `title` (`2#005`, else `2#105`) ⇒ default-locale `media_translations.title` **only when empty** (re-extraction never overwrites edited text); `description` ⇒ default-locale `media_translations.description` when empty;
   - `copyright`, `creator`, `location`, `city`, `province_state`, `country` ⇒ default-locale values of the **custom fields with that handle that are assigned to the media's type** (as legacy `_load_meta_fields()`), written through `SaveCustomFieldValues` honouring each field's `translatable` flag; unassigned handles are skipped (kept only in `metadata.iptc`);
   - `keywords` stay in `metadata` (media has no tags).
6. Returns a `MediaMetadata` value object even with `persist = false` (tests, dry-run sync).

### 4.4 Directory sync and cache clearing

```
php artisan media:sync {--path=} {--dry-run} {--prune} {--force} {--chunk=200}
```

`SyncMediaDirectory` is the single implementation behind the command and the "Sync directory" header action:

1. `$path` is normalised by `MediaPathGuard::directory()`; walk `Storage::disk('media')->allFiles($path)` (skip dotfiles and `config('media.ignore')` globs, skip symlinks, report files failing §4.2 as `rejected`).
2. Per chunk: one `whereIn('path', …)` against `media` **including soft-deleted rows**; a path matching a soft-deleted row is reported as `trashed` (never silently resurrected).
3. For each unknown path (**explicit action only — never as a side effect of rendering an upload form or list**): detect MIME, resolve `MediaType::forMime()`, read dimensions, create `Media` (`uploaded_by = $actor?->id`, `directory` derived from the path, `is_published = true`) and a default-locale translation (title = IPTC title or humanised file stem), then run `ExtractMediaMetadata`. Each file is registered in its own transaction; a failing file is recorded in `failed` and does not stop the run.
4. `--dry-run` writes nothing and reports the would-be `created` list.
5. `--prune` soft-deletes **local** media rows under `$path` whose file no longer exists (with `ClearMediaCache::forMedia()`). Safety abort: nothing is pruned when the walked directory is missing/unreadable, or when more than 50% of the rows under the path would be pruned unless `--force` is given. External media are never pruned.
6. `MediaSyncResult` holds counts and paths for `created`, `skipped` (already registered), `trashed`, `rejected`, `pruned`, `failed`. The command prints a table and exits `0` (`1` when `failed > 0`); the admin modal shows the same result.
7. Re-running is idempotent. It may be scheduled by the owner (`Schedule::command('media:sync')`) but is **not** scheduled by default.

```
php artisan media:clear-cache {--preset=} {--media=} {--force}
```

Deletes derivatives on the `media_cache` disk: all, one preset handle (`ClearMediaCache::forPreset`, files matching `{id}/{handle}-*`), or one media id. Asks for confirmation unless `--force` or `--no-interaction`. Only deletes inside `media_cache`; never touches originals; never reachable via GET.

### 4.5 Seeders, factories and edge cases

- `MediaTypeSeeder` (spec 01): unchanged (five types). `SiteSettingsSeeder` (spec 01 §4.4, amended): seeds the four preset objects and **never overwrites** edited `image_sizes`.
- `DemoContentSeeder` (local/testing only): adds a few generated images (via `MediaFactory::image()` with distinct focal points), one external `https` video URL, `en`/`fr` translations for one image and three images attached to the demo gallery in a defined order. Idempotent on `(disk, path)` and `external_url`.
- `php artisan storage:link` is documented in the README. **No ETL:** nothing reads `c_media`, `r_attachments`, `media/originals` or `phsite_` tables.

**Edge cases**

- A file replaced under the same `path` is not detected by `media:sync`; the derivative signature includes `size_bytes` and dimensions, so re-running `ExtractMediaMetadata` after a manual replacement refreshes derivatives.
- A preset removed after use: URLs and markup degrade to the original image; no 500.
- Focal point on non-raster/external media is ignored and not editable.
- A media attached to content and soft-deleted disappears from public pages immediately; force delete lists the affected contents in its confirmation.
- `alt_text`/`title` fall back to the default locale; nothing falls back across non-default locales.
- A crop preset larger than the source returns the smaller, aspect-correct image (never upscaled), so layout code must use the returned `width`/`height` attributes, not the preset size.
- Deleting a language with media translations is already blocked by spec 01 (`restrictOnDelete`).

---

## 5. Acceptance Criteria (Pest feature tests)

Files: `tests/Unit/Media/{ImageDerivativePlannerTest,MediaPathGuardTest,HttpsMediaUrlTest}.php`, `tests/Feature/Media/{ImagePresets,FocalPoint,DerivativeCache,DerivativeRoute,SizedInsertion,RichtextMediaResolver,Upload,ExternalMedia,Metadata,SyncCommand,ClearCacheCommand,Attachments,Security}Test.php`, `tests/Feature/Admin/{MediaResource,MediaTypeResource,ContentMediaRelationManager,SiteSettingsMediaTab}Test.php`. Filament pages via `Livewire::test()`; models via factories only (`MediaFactory::image()`, `UserFactory::admin()/editor()`); `Storage::fake('media')` and `Storage::fake('media_cache')`; time via `$this->travelTo()`.

### 5.1 Presets: scale vs crop
1. **Seeded presets** — Given `migrate:fresh --seed`, Then `SiteSettings::get()->image_sizes` equals `thumb` crop 120×120, `small` scale 255 (`height` null), `medium` scale 480, `large` scale 795, and `imagePresets()` returns four `ImagePreset` objects.
2. **Scale** — Given a 1000×500 image and `medium` (scale 480), When the derivative is generated, Then it is 480×240 with the aspect ratio kept; Given 600×3000 ⇒ 480×2400; Given 300×200 ⇒ passthrough (no re-encode, original dimensions).
3. **Crop** — Given a 1000×500 image and `thumb` (crop 120×120), Then the derivative is exactly 120×120; Given a 100×100 source ⇒ 100×100 (never upscaled).
4. **Planner datasets** — Given the worked examples in §3.3 as a dataset, Then `plan()` returns exactly the listed window, offset and output size for every row.
5. **Custom preset** — Given an Admin adds preset `banner` crop 1200×300 on the settings page, When saved, Then `site_settings.image_sizes.banner = {mode: crop, width: 1200, height: 300}`, the size appears in the block `Select`, and `publicUrl('banner')` produces a derivative route URL.
6. **Preset validation** — Given `crop` without `height`, `scale` with a posted `height` (stored `null`), `width = 5`, `mode = zoom`, a duplicate or malformed handle (`Big Size`), a missing/removed `thumb|small|medium|large`, or more than 20 presets, Then validation fails and the row is unchanged.
7. **Editor access** — Given an Editor, When opening the settings page or posting presets, Then 403 and nothing changes.

### 5.2 Focal-point cropping and cache flush
8. **Coordinates** — Given a 1000×500 image with `focal_x = 0.9`, When the `thumb` plan is computed, Then the window is 500×500 at (500, 0) (clamped to the right edge); with `focal_x = 0.1` at (0, 0); with `0.5` at (250, 0); an 800×600 image with `focal_y = 1.0` and crop 400×200 ⇒ window at (0, 200).
9. **Pixel check** — Given a generated image with a red block at the right edge and `focal_x = 0.95`, When `thumb` is generated, Then the derivative's centre pixel is red; with `focal_x = 0.05` it is not.
10. **Defaults and range** — Given a new upload, Then `focal_x = focal_y = 0.500`; When `UpdateMedia` receives `focal_x = 1.2`, `-0.1` or `abc`, Then validation fails and the stored value is unchanged; `0.3333` is stored as `0.333`.
11. **Picker** — Given the `EditMedia` form for an image, Then the focal picker is rendered with the current values; for external or non-image media it is absent; When `focal_x`/`focal_y` are submitted, Then they persist (Livewire test of the state paths).
12. **Flush on focal change** — Given cached `thumb`/`small` derivatives for media A and B, When A's focal point changes, Then A's derivatives are deleted, B's remain, and the next `publicUrl('thumb')` for A has a different `?v=`; changing only `alt_text` does not flush.
13. **Flush on preset change** — Given cached derivatives, When an Admin changes `thumb` to crop 150×150 and saves, Then `media_cache` holds no files and `publicUrl('thumb')` carries a new `?v=`; saving unchanged presets does not flush.
14. **Scale ignores focal** — Given a scale preset, When the focal point changes, Then the scale derivative's signature is unchanged.

### 5.3 Derivative caching and route
15. **Lazy and cached** — Given no derivative, When `GET /media/{id}/medium/photo.jpg` is requested, Then 200, `Content-Type: image/jpeg`, `X-Content-Type-Options: nosniff` and a file exists at `{id}/medium-{sig}.jpg`; a second request does not re-render (the image manager is not invoked, file `mtime` unchanged).
16. **Cache headers** — Given `?v` equals the current signature, Then `Cache-Control` contains `immutable` and `max-age=31536000`; a wrong/missing `v` yields `max-age=300`; `ETag` equals the signature.
17. **Filename ignored** — Given any `{filename}` (including `..%2f..%2fetc%2fpasswd`), Then the response is the derivative of `{id}` or a 404 for an unroutable URL, and no other file is read.
18. **Visibility** — Given unpublished, soft-deleted or external media, When requested as a guest, Then 404; an Admin may fetch an unpublished image's derivative.
19. **Unknown size** — Given `/media/{id}/nope/x.jpg` or a removed preset, Then 404; `original` ⇒ 302 to the original URL; `publicUrl('nope')` returns the original URL.
20. **Non-raster and oversize** — Given a PDF or an image above `media.max_pixels`, Then the derivative route returns 404 and no stack trace is produced.
21. **Delete cleanup** — Given cached derivatives, When the media is soft-deleted, Then its derivatives are removed; force delete also removes the original (local) and never touches a file for an external item.
22. **No leakage** — Given a JPEG with GPS EXIF, Then the derivative contains no EXIF/GPS data.

### 5.4 Sized image insertion (blocks and richtext)
23. **Block selector** — Given a content type with `has_blocks`, Then the `hero` and `media_embed` blocks contain a size `Select` whose options are exactly the current preset handles plus `original`, including a custom `banner` preset; for `media_embed` it is hidden when `source = url`.
24. **Block save** — Given a `hero` with `image_id` and `image_size = banner`, When saved via `SaveContentBlocks`, Then `data.image_size` is stored; an unknown handle (`zzz`) fails validation with nothing stored.
25. **Block render** — Given a published page with a `hero` (`image_size = small`) and a `media_embed` (`size = thumb`), When requested, Then the HTML contains `<img>` tags whose `src` are the `small` and `thumb` derivative URLs, `width`/`height` attributes from the plan, `loading` attributes and the translated `alt` for the page locale.
26. **Missing/removed** — Given a block whose media is soft-deleted or unpublished, or whose preset was removed, Then the page returns 200; the image is omitted (deleted/unpublished) or falls back to the original URL (removed preset).
27. **Richtext insertion** — Given the `RichEditor` of a `richtext` field, Then the "Insert media" action offers the media picker (published images only, directory filter) and a size `Select` listing the presets; submitting inserts `<cms-media id="12" size="medium" …></cms-media>` and nothing else (no URL).
28. **Richtext sanitising** — Given stored HTML `<cms-media id="12" size="medium" onclick="x()" style="x" src="javascript:x"></cms-media>` and `<cms-media id="abc" size="medium"></cms-media>`, When saved, Then only `id`, `size`, `align`, `caption` survive on the first and the second is removed.
29. **Richtext resolution** — Given richtext with `<cms-media id="{A}" size="medium">` and `<cms-media id="{B}" size="thumb" align="center" caption="1">`, When the page renders in `fr`, Then the output contains an `<img>` with A's `medium` derivative URL and a `<figure class="cms-media cms-media--center">` with B's `thumb` URL, `alt` from the `fr` `alt_text` (falling back to `en`), and a `<figcaption>` with the escaped translated title; no `<cms-media>` element remains.
30. **Render-time resolution** — Given stored richtext referencing `medium`, When the `medium` preset changes from 480 to 600, Then the same page serves a derivative with the new signature without re-saving the content.
31. **Unresolvable** — Given `<cms-media id="999999" size="medium">` or media that is trashed/unpublished, Then the element is replaced by an empty string, the page responds 200 and a warning is logged.
32. **Query budget** — Given a page with ten `<cms-media>` elements, Then media are loaded with a single query (query-log assertion).
33. **XSS** — Given a media title `"><script>alert(1)</script>` and `alt_text` containing quotes, Then output attributes and caption are escaped and no executable script appears.

### 5.5 Upload, security and external media
34. **Upload** — Given an Editor uploading `Holiday Photo.JPG` (valid JPEG) into `trips/2026`, Then the file is stored under a sanitised unique name in `trips/2026`, a `media` row exists with `directory = trips/2026`, detected `mime_type`, `width/height`, `uploaded_by`, the `image` `media_type_id`, focal `0.5/0.5` and an `en` translation titled from the file stem; a second upload of the same name gets a `-2` suffix.
35. **Allow-list** — Given `shell.php`, `a.php.jpg` containing PHP text, `evil.svg`, `page.html`, a `.jpg` that is really a PDF, a zero-byte file and an oversized file, Then each is rejected (dataset-driven), nothing is stored on disk and no row is created; a real `.png`, `.webp` and `.pdf` pass.
36. **Path traversal** — Given `directory` or `new_directory` values `../x`, `a/../../b`, `/etc`, `C:\x`, `.hidden`, `a\0b`, a segment containing `;`, or a path over 500 characters, Then `UnsafeMediaPathException` and nothing is written; `MediaPathGuardTest` covers normalisation (`a//b/` ⇒ `a/b`).
37. **No client name** — Given a client file name containing traversal characters, Then the stored name is the sanitised slug and the original name is never used in a path.
38. **External media** — Given an Editor creating external media with `https://cdn.example.com/v.mp4`, type `video` and a title, Then `is_external = true`, `path` is `NULL`, `external_url` is stored, no HTTP request was made (`Http::assertNothingSent()`), `publicUrl()` returns the URL and no derivative route is generated for any size.
39. **HTTPS validation** — Given `http://x.com/a`, `javascript:alert(1)`, `data:text/html,x`, `ftp://x/a`, `https://user:pw@x.com/a`, `https://127.0.0.1/a`, `https://[::1]/a`, `https://localhost/a`, `https://x.com:8443/a` and a 3000-character URL, Then each fails; `https://www.youtube.com/watch?v=abc` passes.
40. **Embed rendering** — Given external media on an `embed_hosts` host, Then the viewer renders the sandboxed `<iframe>` with `loading="lazy"`; on another host a plain link with `rel="noopener noreferrer"`; a stored non-https URL renders no embed.
41. **Authorization** — Given an Editor, Then Media and its Actions work, but `MediaTypeResource`, force delete, the "Clear image cache" action and prune return 403/`AuthorizationException`; a guest cannot reach any admin media URL.

### 5.6 EXIF/IPTC extraction
42. **EXIF** — Given a JPEG fixture with `DateTimeOriginal = 2020:05:17 14:03:09`, camera make/model and GPS tags, When `ExtractMediaMetadata` runs, Then `metadata.captured_at` is the parsed UTC ISO-8601 value (not the raw string), `metadata.exif` holds only whitelisted keys, and no GPS key is stored.
43. **Bad dates and no EXIF** — Given `0000:00:00 00:00:00`, a PNG, or a corrupt EXIF block, Then extraction does not throw, `captured_at` falls back to the file mtime and no EXIF keys are stored.
44. **IPTC mapping** — Given a JPEG with IPTC object name, keywords, copyright, by-line, caption, city and country, Then the default-locale `title` and `description` are set from IPTC when empty, `metadata.iptc.keywords` is a sorted unique list, and `copyright`/`creator`/`city`/`country` values are written **only** for custom fields assigned to the image media type (an unassigned field is skipped and stays only in `metadata.iptc`).
45. **No overwrite** — Given an edited `title`, When "Re-extract metadata" runs, Then the edited title is kept.
46. **Charset and caps** — Given an ISO-8859-1 IPTC caption with `é` and control characters and a 5000-character value, Then the stored value is valid UTF-8, control characters are stripped and the length is ≤ 1000.
47. **External media** — Given external media, Then `ExtractMediaMetadata` is a no-op (no file access, no HTTP).

### 5.7 `media:sync`, `media:clear-cache`, admin actions
48. **Register new** — Given three allowed files on the `media` fake disk (one in a sub-directory, one with IPTC) and no rows, When `php artisan media:sync` runs, Then three rows exist with correct `directory`, MIME, type, dimensions, an `en` translation and the IPTC-derived title, and the command exits 0 reporting `created = 3`.
49. **Idempotent** — Given a second run, Then `created = 0`, `skipped = 3` and no row is duplicated.
50. **Dry run** — Given `--dry-run`, Then the would-be list is printed and no row, translation or derivative is created.
51. **Rejected and ignored** — Given `.DS_Store`, `Thumbs.db`, `x.php`, `y.svg` and a symlink pointing outside the root, Then none is registered and rejected files are listed as `rejected`.
52. **Trashed** — Given a soft-deleted row for an existing file, Then the path is reported as `trashed` and is not re-registered.
53. **Prune** — Given a row whose file is gone, When run with `--prune`, Then the row is soft-deleted and its derivatives removed; without `--prune` it is untouched; external media are never pruned; pruning more than 50% of the rows under the path aborts unless `--force`; an unreadable/missing path prunes nothing.
54. **Scoped path** — Given `--path=trips`, Then only files under `trips/` are processed; `--path=../x` fails with `UnsafeMediaPathException`.
55. **No side effects** — Given rendering the upload form, the media list or a content picker with unregistered files on disk, Then no `media` row is created.
56. **Admin action** — Given an Editor using "Sync directory" with dry-run on, Then the result modal shows the preview and nothing is written; with dry-run off, rows are created; the prune toggle is refused for Editors (`manage-structure`).
57. **Clear cache command** — Given derivatives for `thumb` and `small` of two media, When `media:clear-cache --preset=thumb --force` runs, Then only `thumb-*` files are removed; `--media={id}` removes that media's folder only; with neither option and `--force`, all derivatives are removed; originals are never touched; without `--force` it asks for confirmation.
58. **Cache action is not GET** — Given a GET to any admin clear-cache URL, Then no cache is cleared (no route/405); the Filament action runs only through Livewire and requires `manage-structure`.

### 5.8 Admin resources, translations and custom fields
59. **MediaTypeResource** — Given an Admin, Then the resource lists the five seeded types with counts and the `FieldAssignmentsRelationManager` appears on the edit page only; `handle` is immutable; deleting a type that has media raises `MediaTypeInUseException`; Given an Editor, Then 403 and it is absent from navigation.
60. **Custom fields** — Given `copyright` (neutral) and `description` (translatable) assigned to `image`, When saving a media with `copyright = "ACME"` and `fr.description = "Texte"`, Then `media.fields = {"copyright":"ACME"}`, `media_translations.fields` (fr) holds `description`, an unassigned handle is dropped, and a required field left empty fails with nothing written.
61. **Per-locale translations** — Given active `en` and `fr`, When saving `title`/`alt_text` for both, Then two `media_translations` rows exist; saving `fr` with all inputs empty creates no row; a missing default-locale title fails; rendered markup in `fr` uses the `fr` alt text and falls back to `en` when absent.
62. **Directory filter** — Given media in `''`, `trips`, `trips/2026` and `docs`, When filtering by `trips`, Then only `trips` rows appear; with "include subdirectories", `trips` and `trips/2026`; a directory containing `%` or `_` is matched literally.
63. **Bulk delete** — Given five media, two attached to content, When bulk deleting, Then all five are soft-deleted (derivatives removed) and the notification lists the two attached items with their attachment counts; a row blocked by policy is reported, not skipped silently; restore re-attaches at the old pivot position.
64. **Type change** — Given a changed `media_type_id`, Then previous custom values remain in the JSON as inert orphans and `customFields()` exposes only fields assigned to the new type.

### 5.9 Attachments (`content_media`)
65. **Attach** — Given a gallery content and three media, When attaching them through the relation manager, Then pivot rows exist with `position` 1, 2, 3 in selection order; attaching an already-attached media is ignored (no duplicate, no error); trashed media are not offered.
66. **Reorder** — Given positions 1..3 (A, B, C), When reordered to C, A, B, Then positions are exactly 1, 2, 3 for C, A, B; ids not attached to the content are ignored; `Content::media()`, the public gallery and the viewer's prev/next follow the new order.
67. **Detach** — Given three attachments, When detaching B, Then only the pivot row is removed (the media remains), the remaining positions are renumbered 1..2 and the public gallery no longer lists B.
68. **Public** — Given attached media of which one is unpublished and one trashed, Then the gallery lists only published, non-trashed media using the `thumb` derivative URL, `/gallery/view/{id}` serves the `large` derivative, and unattached ids 404 (spec 04 #39).
69. **Lifecycle** — Given content soft-deleted then restored, or media force-deleted, Then pivot rows follow (`cascadeOnDelete` on force delete) and no orphan pivot rows remain.
70. **Authorization** — Given an Editor, Then attach/reorder/detach succeed; a guest is refused; the Actions throw `AuthorizationException` for users without `ContentPolicy::update`.

### 5.10 Static checks
71. **No raw SQL / client paths** — Given `app/`, Then media code builds queries with bindings only (no string-concatenated SQL, no `DB::raw` with request input) and never derives a storage path from `$_FILES` or a client file name (static grep test).
72. **Single image path** — Given `app/` and `resources/views`, Then content image URLs come only from `Media::publicUrl()`/`originalUrl()` (no hand-built `/storage/media/...` strings).
73. **Config** — Given `config/media.php` and `config/filesystems.php`, Then `media_cache` is not a URL-served disk and no extension in `media.allowed` is in the forbidden list (`svg`, `html`, `js`, `php*`, `swf`, `exe`, `bin`, `dmg`).
74. **Morph map** — Given the booted app, Then `Relation::morphMap()` is unchanged from spec 01 §2.6 and `media`/`media_type` aliases are used.
75. **No legacy** — Given the repository, Then nothing in this phase references `c_media`, `r_attachments`, `media/originals`, `phsite_`, `file_uri`, `site_id`, `view_image(` or a GET-based cache clear.
