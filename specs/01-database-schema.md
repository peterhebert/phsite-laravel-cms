# Spec 01 – Database Schema & Eloquent Models (Phase 1)

Depends on: `specs/00-architecture-and-stack.md`. Sources: `07-stack-and-decisions.md` (wins), `02-database.md` §3/§7, `04-custom-fields.md` §8, `05-content-and-routing.md` §5.2.
**Out of scope:** any legacy ETL/import migration, legacy-to-new column mapping, `content_revisions`, `field_values`, `site_id`, `site_user`.

---

## 1. Scope & Resolved Decisions

| Decision | Result | Source |
|---|---|---|
| Single site | One `site_settings` row; no `site_id` anywhere | 07 §1, §4 |
| Locales | `char(2)` ISO 639-1 `locale` columns, FK to `languages.code` | 07 §1 |
| Roles | `users.role` string column cast to `Role` enum; default `editor` | 07 §3 |
| Custom field values | JSON `fields` columns on owning rows; no EAV table | 07 §5 |
| Publish state | `status`, `published_at`, `expires_at` on `content_translations` (not on `contents`) | spec 00 #11 |
| Component pages | `content_translations.content_blocks` JSON | `.clinerules` §3 |
| Tags | `tags` + `content_tag` pivot | spec 00 #10 |
| Blog URLs | No date segment; `path` is slug-only | spec 00 #12 |
| Labels | `spatie/laravel-translatable` JSON columns | 07 §2 |
| Soft deletes | `contents`, `media` | 00-MASTER-PLAN Phase 1 |
| Revisions | Not in Phase 1 | spec 00 #15 |
| Seeding | Idempotent seeders only | 07 §9 |

Conventions: Laravel 13 anonymous-class migrations; `foreignId()->constrained()`; explicit `nullOnDelete()` / `cascadeOnDelete()` / `restrictOnDelete()` on every FK; `utf8mb4`; `json` columns for translatable labels and field values.

---

## 2. Database Schema & Eloquent Models

### 2.1 Migration order

Files in `database/migrations/` (timestamp prefix ascending):

| # | Name | Creates |
|---|---|---|
| 01 | `create_languages_table` | `languages` |
| 02 | `add_cms_columns_to_users_table` | alters `users` |
| 03 | `create_content_types_table` | `content_types` |
| 04 | `create_media_types_table` | `media_types` |
| 05 | `create_option_lists_tables` | `option_lists`, `option_list_items` |
| 06 | `create_fields_tables` | `fields`, `field_assignments` |
| 07 | `create_contents_table` | `contents` |
| 08 | `create_content_translations_table` | `content_translations` |
| 09 | `create_content_redirects_table` | `content_redirects` |
| 10 | `create_tags_tables` | `tags`, `content_tag` |
| 11 | `create_media_tables` | `media`, `media_translations` |
| 12 | `create_content_media_table` | `content_media` |
| 13 | `create_site_settings_table` | `site_settings` (references `contents`, `content_types`) |

`down()` drops tables in reverse order.

### 2.2 Enums (`app/Enums`)

```php
enum Role: string { case Admin = 'admin'; case Editor = 'editor'; }
enum PublishStatus: string { case Draft = 'draft'; case Published = 'published'; }
enum FieldType: string {
    case Text = 'text'; case Textarea = 'textarea'; case Richtext = 'richtext';
    case List = 'list'; case Media = 'media'; case Directory = 'directory';
}
```

### 2.3 Migrations

#### 01 `languages`

```php
Schema::create('languages', function (Blueprint $table) {
    $table->id();
    $table->char('code', 2)->unique();                 // ISO 639-1: en, fr
    $table->boolean('is_default')->default(false);
    $table->boolean('is_active')->default(true);
    $table->unsignedSmallInteger('position')->default(0);
    $table->timestamps();

    $table->index(['is_active', 'position']);
});
```

Names come from `symfony/intl` (not stored). Exactly one `is_default = true` row, enforced in `SetDefaultLanguage` inside a transaction; the default must be active.

#### 02 `users` (alter; base table from the starter kit)

```php
Schema::table('users', function (Blueprint $table) {
    $table->string('role', 20)->default('editor')->after('password')->index();
    $table->char('locale', 2)->nullable()->after('role');          // admin UI language
    $table->string('timezone', 100)->default('UTC')->after('locale');
    $table->json('fields')->nullable()->after('timezone');          // profile custom fields
    $table->foreign('locale')->references('code')->on('languages')->nullOnDelete()->cascadeOnUpdate();
});
```

`users.email` is unique (starter kit).

#### 03 `content_types`

```php
Schema::create('content_types', function (Blueprint $table) {
    $table->id();
    $table->string('handle', 50)->unique();                          // static_page, blog_entry, blog, gallery
    $table->json('label');                                           // translatable
    $table->string('template', 100);                                 // e.g. 'content.static_page'
    $table->boolean('is_index')->default(false);                     // lists children (blog, gallery)
    $table->foreignId('parent_type_id')->nullable()->constrained('content_types')->nullOnDelete();
    $table->boolean('show_on_home')->default(true);                  // positive logic (legacy index_home was inverted)
    $table->boolean('in_feed')->default(true);                       // positive logic (legacy index_rss was inverted)
    $table->boolean('children_in_menu')->default(true);
    $table->boolean('has_blocks')->default(false);                   // Filament shows the Builder (content_blocks) editor for this type
    $table->timestamps();
});
```

`is_index` no longer implies a date URL segment. `has_blocks` controls whether `ContentResource` renders the `Forms\Components\Builder` bound to `content_translations.content_blocks`; when false the Builder is hidden and `content_blocks` stays `NULL`.

#### 04 `media_types`

```php
Schema::create('media_types', function (Blueprint $table) {
    $table->id();
    $table->string('handle', 50)->unique();                          // image, audio, video, text, application
    $table->json('label');
    $table->string('mime_prefix', 50);
    $table->timestamps();
});
```

#### 05 `option_lists`, `option_list_items`

```php
Schema::create('option_lists', function (Blueprint $table) {
    $table->id();
    $table->string('handle', 100)->unique();
    $table->json('label');
    $table->timestamps();
});

Schema::create('option_list_items', function (Blueprint $table) {
    $table->id();
    $table->foreignId('option_list_id')->constrained()->cascadeOnDelete();
    $table->string('value', 100);
    $table->json('label');
    $table->unsignedInteger('position')->default(0);
    $table->timestamps();

    $table->unique(['option_list_id', 'value']);
    $table->index(['option_list_id', 'position']);
});
```

#### 06 `fields`, `field_assignments`

```php
Schema::create('fields', function (Blueprint $table) {
    $table->id();
    $table->string('handle', 100)->unique();                         // ^[a-z][a-z0-9_]*$
    $table->string('type', 20);                                      // FieldType
    $table->json('label');
    $table->json('rules')->nullable();                               // {"data_type":"email","min":5,"max":512,"exact":null}
    $table->boolean('translatable')->default(true);                  // true => content_translations.fields; false => contents.fields
    $table->boolean('multiple')->default(false);
    $table->foreignId('option_list_id')->nullable()->constrained()->restrictOnDelete();
    $table->timestamps();
});

Schema::create('field_assignments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('field_id')->constrained()->cascadeOnDelete();
    $table->string('owner_type', 30);                                // morph alias: content_type | media_type | site | user
    $table->unsignedBigInteger('owner_id')->nullable();              // null only for owner_type 'user' (all users)
    $table->boolean('required')->default(false);
    $table->unsignedInteger('position')->default(0);
    $table->timestamps();

    $table->unique(['field_id', 'owner_type', 'owner_id']);
    $table->index(['owner_type', 'owner_id', 'position']);
});
```

Site assignments use `owner_type = 'site'`, `owner_id = 1` (the single settings row). Because MySQL treats `NULL` as distinct in unique indexes, `(field_id, 'user', NULL)` duplicates are prevented by `AssignFieldToOwner` (`updateOrCreate`) and a test. Deleting an option list that a field uses is blocked (`restrictOnDelete`).

#### 07 `contents`

```php
Schema::create('contents', function (Blueprint $table) {
    $table->id();
    $table->foreignId('content_type_id')->constrained()->restrictOnDelete();
    $table->foreignId('parent_id')->nullable()->constrained('contents')->restrictOnDelete();
    $table->foreignId('user_id')->constrained()->restrictOnDelete();   // author
    $table->unsignedInteger('position')->default(0);
    $table->boolean('show_in_nav')->default(true);
    $table->json('fields')->nullable();                                // language-neutral custom field values
    $table->timestamps();
    $table->softDeletes();

    $table->index(['parent_id', 'position']);
});
```

`parent_id` is `restrictOnDelete`, so a parent with children cannot be force-deleted; the `DeleteContent` action soft-deletes and blocks (or re-parents) children. `contents` has **no** `status`, `published_at` or `expires_at`. (`content_type_id` is indexed by its FK.)

#### 08 `content_translations`

```php
Schema::create('content_translations', function (Blueprint $table) {
    $table->id();
    $table->foreignId('content_id')->constrained()->cascadeOnDelete();
    $table->char('locale', 2);
    $table->string('title');
    $table->string('subtitle')->nullable();
    $table->string('slug');                                            // slug segment only
    $table->string('path', 700);                                       // materialised, locale-relative, no leading slash
    $table->text('meta_description')->nullable();
    $table->string('status', 20)->default('draft');                    // PublishStatus
    $table->dateTime('published_at')->nullable();                      // UTC
    $table->dateTime('expires_at')->nullable();                        // UTC
    $table->json('fields')->nullable();                                // translatable custom field values
    $table->json('content_blocks')->nullable();                        // Filament Builder state
    $table->timestamps();

    $table->foreign('locale')->references('code')->on('languages')->restrictOnDelete()->cascadeOnUpdate();
    $table->unique(['content_id', 'locale']);
    $table->unique(['locale', 'path']);
    $table->index(['locale', 'status', 'published_at']);
    $table->index(['locale', 'slug']);
    $table->index('expires_at');
});
```

Key length: `locale` (2×4) + `path` (700×4) = 2808 bytes < 3072 (InnoDB DYNAMIC). `slug` and `path` are never empty: the home page keeps its normal path and is selected through `site_settings.home_content_id`; validation rejects titles whose slug is empty.

#### 09 `content_redirects`

```php
Schema::create('content_redirects', function (Blueprint $table) {
    $table->id();
    $table->char('locale', 2);
    $table->string('from_path', 700);
    $table->foreignId('content_id')->constrained()->cascadeOnDelete();
    $table->timestamps();

    $table->foreign('locale')->references('code')->on('languages')->cascadeOnDelete()->cascadeOnUpdate();
    $table->unique(['locale', 'from_path']);
});
```

#### 10 `tags`, `content_tag`

```php
Schema::create('tags', function (Blueprint $table) {
    $table->id();
    $table->string('slug', 100)->unique();
    $table->json('name');                                              // translatable {"en":"Travel","fr":"Voyage"}
    $table->timestamps();
});

Schema::create('content_tag', function (Blueprint $table) {
    $table->foreignId('content_id')->constrained()->cascadeOnDelete();
    $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
    $table->primary(['content_id', 'tag_id']);
    $table->index('tag_id');
});
```

#### 11 `media`, `media_translations`

```php
Schema::create('media', function (Blueprint $table) {
    $table->id();
    $table->foreignId('media_type_id')->nullable()->constrained()->nullOnDelete();
    $table->string('disk', 50)->default('media');
    $table->string('path', 700)->nullable();                           // relative to disk; null when external
    $table->string('directory', 700)->default('');                     // path minus filename, for browsing/sync
    $table->boolean('is_external')->default(false);
    $table->string('external_url', 2048)->nullable();
    $table->string('mime_type', 100)->nullable();
    $table->unsignedBigInteger('size_bytes')->nullable();
    $table->unsignedInteger('width')->nullable();
    $table->unsignedInteger('height')->nullable();
    $table->decimal('focal_x', 4, 3)->default(0.500);                  // focal point, 0.000 (left) .. 1.000 (right); used by crop presets
    $table->decimal('focal_y', 4, 3)->default(0.500);                  // focal point, 0.000 (top) .. 1.000 (bottom)
    $table->json('metadata')->nullable();                              // EXIF/IPTC
    $table->json('fields')->nullable();                                // language-neutral custom fields
    $table->boolean('is_published')->default(true);
    $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->softDeletes();

    $table->unique(['disk', 'path']);
    $table->index('directory', 'media_directory_index');
});

Schema::create('media_translations', function (Blueprint $table) {
    $table->id();
    $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
    $table->char('locale', 2);
    $table->string('title')->nullable();
    $table->string('subtitle')->nullable();
    $table->text('description')->nullable();
    $table->string('alt_text')->nullable();
    $table->json('fields')->nullable();                                // translatable custom fields
    $table->timestamps();

    $table->foreign('locale')->references('code')->on('languages')->restrictOnDelete()->cascadeOnUpdate();
    $table->unique(['media_id', 'locale']);
});
```

`focal_x` / `focal_y` (`decimal(4,3)`, NOT NULL, default `0.500`) hold the normalised focal point (fraction of width/height, range 0–1) used by `crop` presets (spec 05 §3). They default to the image centre, so existing and non-image rows behave as a centred crop. Casts: `decimal:3` (string-safe) exposed as floats via accessors; validation `numeric|between:0,1`.

`unique(['disk','path'])` = 50×4 + 700×4 = 3000 bytes (< 3072). External media have `path = NULL` (NULLs are distinct). `directory` is indexed with a prefix length on MySQL (`DB::statement` or `$table->index(...)` with a shortened column) if the key would exceed 3072 bytes; 700×4 = 2800 fits.

#### 12 `content_media`

```php
Schema::create('content_media', function (Blueprint $table) {
    $table->foreignId('content_id')->constrained()->cascadeOnDelete();
    $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
    $table->unsignedInteger('position')->default(0);
    $table->primary(['content_id', 'media_id']);
    $table->index(['content_id', 'position']);
    $table->index('media_id');
});
```

#### 13 `site_settings` (single row)

```php
Schema::create('site_settings', function (Blueprint $table) {
    $table->id();
    $table->string('theme', 100)->default('default');
    $table->string('timezone', 100)->default('UTC');
    $table->char('default_locale', 2);
    $table->foreignId('home_content_id')->nullable()->constrained('contents')->nullOnDelete();
    $table->foreignId('default_content_type_id')->nullable()->constrained('content_types')->nullOnDelete();
    $table->unsignedSmallInteger('posts_per_page')->default(10);
    $table->unsignedSmallInteger('thumbs_per_page')->default(30);
    $table->json('image_sizes');                                       // presets: {"thumb":{"mode":"crop","width":120,"height":120},"small":{"mode":"scale","width":255,"height":null},...}
    $table->foreignId('webmaster_id')->nullable()->constrained('users')->nullOnDelete();
    $table->foreignId('editor_id')->nullable()->constrained('users')->nullOnDelete();
    $table->json('title')->nullable();                                 // translatable
    $table->json('subtitle')->nullable();                              // translatable
    $table->json('keywords')->nullable();                              // translatable
    $table->json('fields')->nullable();                                // site metadata custom fields
    $table->timestamps();

    $table->foreign('default_locale')->references('code')->on('languages')->restrictOnDelete()->cascadeOnUpdate();
});
```

Single-row guarantee: `SiteSettings::get()` uses `firstOrCreate(['id' => 1])`; no create route exists; a test asserts `count() === 1` after seeding.

### 2.4 Index summary

| Table | Keys / indexes |
|---|---|
| `languages` | PK; unique `code`; index `(is_active, position)` |
| `users` | PK; unique `email`; index `role`; FK `locale` |
| `content_types` | PK; unique `handle`; FK `parent_type_id` |
| `media_types` | PK; unique `handle` |
| `option_lists` | PK; unique `handle` |
| `option_list_items` | PK; unique `(option_list_id, value)`; index `(option_list_id, position)` |
| `fields` | PK; unique `handle`; FK `option_list_id` (restrict) |
| `field_assignments` | PK; unique `(field_id, owner_type, owner_id)`; index `(owner_type, owner_id, position)` |
| `contents` | PK; index `(parent_id, position)`; FKs type/parent/user (restrict) |
| `content_translations` | PK; unique `(content_id, locale)` and `(locale, path)`; index `(locale, status, published_at)`, `(locale, slug)`, `expires_at` |
| `content_redirects` | PK; unique `(locale, from_path)`; FK `content_id` |
| `tags` | PK; unique `slug` |
| `content_tag` | PK `(content_id, tag_id)`; index `tag_id` |
| `media` | PK; unique `(disk, path)`; index `directory`; FK `media_type_id` |
| `media_translations` | PK; unique `(media_id, locale)` |
| `content_media` | PK `(content_id, media_id)`; index `(content_id, position)`, `media_id` |
| `site_settings` | PK; FKs home content, default type, users, `default_locale` |

### 2.5 Eloquent models

All models: `declare(strict_types=1)`, `HasFactory`, explicit `$fillable` (no `$guarded = []`), a `casts()` method, typed relationship return types. Translatable models use `Spatie\Translatable\HasTranslations` with `public array $translatable`.

| Model | Notes |
|---|---|
| `Language` | casts `is_default`, `is_active` bool, `position` int; scopes `active()`, `default()`; accessor `name(?string $inLocale)` via `Symfony\Component\Intl\Languages::getName()` |
| `User` | casts `role` → `Role`, `fields` array, `password` hashed; `role` not mass-assignable from profile forms; `isAdmin(): bool`; `contents(): HasMany`; `language(): BelongsTo` (`locale` → `code`) |
| `ContentType` | translatable `label`; bool casts (incl. `has_blocks`); `contents()`, `parentType()`, `childTypes()`, `fieldAssignments(): MorphMany` (alias `content_type`) |
| `MediaType` | translatable `label`; `media()`, `fieldAssignments(): MorphMany` (alias `media_type`) |
| `OptionList` / `OptionListItem` | translatable `label`; `OptionList::items()` ordered by `position`; `OptionListItem::list()` |
| `Field` | translatable `label`; casts `type` → `FieldType`, `rules` array, `translatable`/`multiple` bool; `optionList()`, `assignments()`; `validationRules(bool $required): array` maps JSON rules to Laravel rules (`04` §8.3) |
| `FieldAssignment` | casts `required` bool, `position` int; `field(): BelongsTo`, `owner(): MorphTo`; scope `forOwner()` ordered by `position` |
| `Content` | `SoftDeletes`, `HasCustomFields`; casts `fields` array, `show_in_nav` bool; relations below |
| `ContentTranslation` | casts `status` → `PublishStatus`, `published_at`/`expires_at` datetime, `fields`/`content_blocks` array; `content()`, `language()`; `scopePublished()`; `isPublished()` |
| `ContentRedirect` | `content(): BelongsTo` |
| `Tag` | translatable `name`; `contents(): BelongsToMany`; route key `slug` |
| `Media` | `SoftDeletes`, `HasCustomFields`; casts `is_external`, `is_published` bool, `metadata`/`fields` array; `type()`, `translations()`, `contents()`, `uploader()` |
| `MediaTranslation` | cast `fields` array; `media()`, `language()` |
| `SiteSettings` | `$table = 'site_settings'`; translatable `title`, `subtitle`, `keywords`; casts `image_sizes`/`fields` array; `homeContent()`, `defaultContentType()`, `webmaster()`, `editor()`; static `get(): self` cached with `Cache::rememberForever('site_settings')`, flushed on `saved`/`deleted` |

`Content` relationships:

- `type(): BelongsTo` (`content_type_id`), `parent(): BelongsTo`, `children(): HasMany` ordered by `position`, `author(): BelongsTo` (`user_id`).
- `translations(): HasMany`; `translation(?string $locale = null): HasOne` filtered by `locale` (default `app()->getLocale()`).
- `tags(): BelongsToMany` (`content_tag`, no timestamps).
- `media(): BelongsToMany` (`content_media`, `withPivot('position')`, `orderByPivot('position')`).
- `redirects(): HasMany`.
- Scope `publishedIn(string $locale)`: `whereHas('translations', fn ($q) => $q->where('locale', $locale)->published())`.

`ContentTranslation::scopePublished()` is the authoritative definition of public visibility:

```php
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Translations publicly visible at the given moment.
 *
 * @param  Builder<ContentTranslation>  $query
 * @return Builder<ContentTranslation>
 */
public function scopePublished(Builder $query, ?CarbonInterface $at = null): Builder
{
    $at ??= now();

    return $query
        ->where($query->qualifyColumn('status'), PublishStatus::Published->value)
        ->where(function (Builder $q) use ($at): void {
            $q->whereNull($q->qualifyColumn('published_at'))
                ->orWhere($q->qualifyColumn('published_at'), '<=', $at);
        })
        ->where(function (Builder $q) use ($at): void {
            $q->whereNull($q->qualifyColumn('expires_at'))
                ->orWhere($q->qualifyColumn('expires_at'), '>', $at);
        });
}
```

Semantics: `published_at = $at` is visible (inclusive); `expires_at = $at` is hidden (exclusive); `draft` is never visible whatever the dates. Soft-deleted `Content` is excluded only when reached through `Content` (default soft-delete scope), so public queries must go through `Content::publishedIn()` or `->whereHas('content')`, never query `content_translations` alone for public output. Instance helper `isPublished(?CarbonInterface $at = null): bool` mirrors the scope.

### 2.6 Morph map

Registered once in `App\Providers\AppServiceProvider::boot()`:

```php
use Illuminate\Database\Eloquent\Relations\Relation;

Relation::enforceMorphMap([
    'content' => \App\Models\Content::class,
    'content_translation' => \App\Models\ContentTranslation::class,
    'content_type' => \App\Models\ContentType::class,
    'media' => \App\Models\Media::class,
    'media_type' => \App\Models\MediaType::class,
    'user' => \App\Models\User::class,
    'site' => \App\Models\SiteSettings::class,
]);
```

Rules:

1. Use `enforceMorphMap` (not `morphMap`) so unmapped models throw `ClassMorphViolationException`; stored `owner_type` is always an alias.
2. Only `field_assignments.owner_type` is a morph column in Phase 1. Allowed owner aliases there: `content_type`, `media_type`, `site`, `user`. `AssignFieldToOwner` validates this list; the other aliases exist for Filament and future morphs.
3. Aliases are permanent stored identifiers; renaming one requires a data migration.
4. The map lives in the service provider so it is active in tests; tests never re-register it.

---

## 3. Admin (Filament) & Public (Blade) Flows

Schema-level flows only; screens are specified in later specs.

- **Filament binding:** `ContentResource` edits `contents` columns plus a locale-tabbed repeater over `content_translations` (title, subtitle, slug, status, published_at, expires_at, `fields`, `content_blocks` via `Forms\Components\Builder`) and `Select::multiple()->relationship('tags')`. Custom-field inputs derive from `field_assignments` of the content's type: translatable fields write to the translation `fields`, the rest to `contents.fields`.
- **Public queries** always go through `ContentTranslation::published()` for the request locale and exclude soft-deleted contents: `ContentTranslation::query()->published()->where('locale', $locale)->where('path', $path)->whereHas('content')`.
- **Policies:** `ContentPolicy`, `MediaPolicy`, `TagPolicy` allow Admin and Editor; `UserPolicy` and structure/settings resources require `manage-users` / `manage-structure` / `manage-settings`.
- **Form Requests:** none for admin (Filament validation + Actions). Public: `SearchRequest` (`q` string, max 100).

---

## 4. Business Rules, Actions & Seeders

### 4.1 Validation rule mapping

| Column | Rule |
|---|---|
| `languages.code` | `required\|size:2\|alpha\|lowercase\|unique:languages,code`, and `Symfony\Component\Intl\Languages::exists()` |
| `content_translations.slug` | `required\|max:255\|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/`; not reserved, not `^p\d+$`, not `view`, not an active locale code |
| `content_translations.path` | system-generated, unique per locale |
| `content_translations.status` | `Rule::enum(PublishStatus::class)` |
| `content_translations.expires_at` | `nullable\|date\|after:published_at` when both present |
| `fields.handle` | `required\|regex:/^[a-z][a-z0-9_]*$/\|unique:fields,handle`; not a reserved view key |
| `fields.type` | `Rule::enum(FieldType::class)` |
| `tags.slug` | `required\|alpha_dash\|unique:tags,slug` |
| `media.path` | unique per disk; no `..` segments |
| `users.role` | `Rule::enum(Role::class)` |
| `media.focal_x`, `media.focal_y` | `required\|numeric\|between:0,1` (max 3 decimals) |
| `site_settings.image_sizes` | non-empty object keyed by preset handle (`^[a-z][a-z0-9_]{0,29}$`, max 20 presets, `thumb`, `small`, `medium`, `large` always present and not removable); each value `{mode, width, height}`: `mode` `in:scale,crop`; `width` `required\|integer\|min:16\|max:4096`; `height` `required\|integer\|min:16\|max:4096` when `mode = crop`, `null` when `mode = scale` (see spec 02 §4.1) |

### 4.2 Actions (names fixed here; behaviour specified in later specs)

| Action | Responsibility |
|---|---|
| `Languages\SetDefaultLanguage` | Transactionally move `is_default`; default must be active |
| `Content\SaveContentTranslation` | Validate; sibling-unique slug (`-2` suffix); compute `path`; write `content_redirects` for the old path; purify richtext; save `fields` / `content_blocks` |
| `Content\RebuildContentPaths` | Recompute `path` for a content and its descendants in one locale in one transaction; validation error if an ancestor has no translation in that locale |
| `Content\DeleteContent` | Transactional soft delete; block (or re-parent) when children exist |
| `Fields\AssignFieldToOwner` | `updateOrCreate` on `(field_id, owner_type, owner_id)`; validates the owner alias |
| `Fields\SaveCustomFieldValues` | Split values by `fields.translatable` into parent/translation JSON; validate from definitions |
| `Tags\SyncContentTags` | Sync pivot; create tags by slug |

### 4.3 Edge cases

- A translation whose parent has no translation in that locale is rejected at save; it can never produce an unbounded loop (the legacy `generate_uri()` hang).
- Sibling slug collision: suffix `-2`, `-3`, …
- Soft-deleted content keeps its `(locale, path)` reserved (the unique index still applies), so `restore` is always safe; force delete frees the path.
- Deleting a language with translations is blocked (`restrictOnDelete`); deactivating the default or an in-use language is blocked by the action.
- Force-deleting the home content sets `site_settings.home_content_id` to `NULL`; a soft-deleted home content keeps the id, and the public resolver treats a trashed home as absent (auto home).
- `expires_at <= published_at` is rejected.
- `fields` keys not matching an assigned field are retained as orphan values but never exposed to templates.

### 4.4 Seeders (idempotent; no legacy data)

Called from `DatabaseSeeder` in this order:

| Seeder | Natural key | Creates |
|---|---|---|
| `LanguageSeeder` | `code` | `en` from `config('app.locale')` (`is_default`, `is_active`, `position 1`) |
| `SiteSettingsSeeder` | `id = 1` | theme `default`, timezone `UTC`, `default_locale` = default language, `posts_per_page 10`, `thumbs_per_page 30`, `image_sizes {"thumb":{"mode":"crop","width":120,"height":120},"small":{"mode":"scale","width":255,"height":null},"medium":{"mode":"scale","width":480,"height":null},"large":{"mode":"scale","width":795,"height":null}}` (never overwritten once edited), title `{en: config('app.name')}` |
| `ContentTypeSeeder` | `handle` | `static_page` (children_in_menu true, show_on_home false, in_feed false, **has_blocks true**), `blog_entry` (show_on_home true, in_feed true, children_in_menu false), `blog` and `gallery` (`is_index` true, children_in_menu false, show_on_home false, in_feed false); templates `content.<handle>`; sets `site_settings.default_content_type_id` to `static_page` |
| `MediaTypeSeeder` | `handle` | `image`, `audio`, `video`, `text`, `application`; `mime_prefix` = handle |
| `FieldSeeder` | `handle` | `body` (richtext), `description` (text), `copyright` (text), all translatable; assignments: `body` + `description` → all four content types; `copyright` → `site` (owner_id 1, required) |
| `AdminUserSeeder` | `email` | Admin from `ADMIN_NAME` / `ADMIN_EMAIL` / `ADMIN_PASSWORD`; skip if any admin exists; throw in production when the password is unset |
| `DemoContentSeeder` | slug | Local/testing only: home page, nested page, blog with entries (one scheduled in the future, one expired, one with a draft `fr` translation), gallery, tags, one page using `content_blocks` |

Required factories: `LanguageFactory`, `UserFactory` (states `admin()`, `editor()`), `ContentTypeFactory`, `MediaTypeFactory`, `ContentFactory`, `ContentTranslationFactory` (states `published()`, `draft()`, `scheduled()`, `expired()`), `TagFactory`, `MediaFactory`, `MediaTranslationFactory`, `FieldFactory`, `FieldAssignmentFactory`, `OptionListFactory`.

No ETL: no seeder, migration or command may read legacy tables or SQL/CSV dumps.

---

## 5. Acceptance Criteria (Pest feature tests)

**Migrations**
1. Given an empty DB, When `migrate:fresh` runs, Then all 17 Phase 1 tables exist with the columns, unique constraints and foreign keys in §2.3, and `field_values` and `content_revisions` do not exist.
2. Given the migrations, When all are rolled back, Then every table is dropped with no FK error.

**Constraints**
3. Given a translation `(content 1, en, path "about")`, When inserting `(content 2, en, path "about")`, Then a unique violation is raised; inserting `(content 2, fr, path "about")` succeeds.
4. Given a translation `(content 1, en)`, When inserting another `(content 1, en)`, Then a unique violation is raised.
5. Given a translation with `locale = 'xx'` not in `languages`, When saved, Then a foreign key violation is raised.
6. Given a content with children, When the parent is force-deleted, Then it is blocked; Given `site_settings.home_content_id` pointing at a content, When that content is force-deleted, Then `home_content_id` becomes `NULL`.
7. Given a content/tag pair, When attaching the same pair twice, Then the composite primary key prevents a duplicate; When the content is force-deleted, Then its pivot rows are removed.
8. Given a field assignment `(field, content_type, 1)`, When inserting the same triple, Then a unique violation is raised.

**`ContentTranslation::scopePublished()`**
9. Given eight `en` translations with `(status, published_at, expires_at)`: A `(published, null, null)`, B `(published, past, null)`, C `(published, now, null)`, D `(published, future, null)`, E `(published, past, past)`, F `(published, null, now)`, G `(published, null, future)`, H `(draft, past, null)`, When calling `ContentTranslation::published($now)->pluck('id')` with a frozen `$now`, Then exactly A, B, C and G are returned.
10. Given a translation with `published_at = 2029-12-31` and `expires_at = 2030-01-02`, When calling `published(Carbon::parse('2029-12-30'))`, Then it is excluded; with `2030-01-01` it is included; with `2030-01-02` it is excluded.
11. Given a content with a published `en` and a draft `fr` translation, When calling `Content::publishedIn('fr')`, Then the result is empty; `publishedIn('en')` returns the content.
12. Given a soft-deleted content with a published translation, When resolving by path with `ContentTranslation::published()->whereHas('content')`, Then it is not found.
13. Given each case in #9, Then `isPublished($now)` equals membership in the scope result.

**Casts & relationships**
14. Given a saved `User` with `role = 'admin'`, Then `$user->role` is `Role::Admin`; assigning an invalid role string throws `ValueError`.
15. Given a translation saved with `fields` and `content_blocks` arrays, When reloaded, Then both equal the input, `status` is a `PublishStatus`, and `published_at` is a `Carbon` instance.
16. Given a `Field` with label `{"en":"Body","fr":"Corps"}`, When the locale is `fr`, Then `$field->label` is `Corps`; for an unsupported locale it falls back to `en`.
17. Given a `Content` with attached `media` and `children` having positions, Then both are returned ordered by `position`.
18. Given seeded data, Then `SiteSettings::get()` returns the single row, a second call is served from cache, and saving flushes the cache.

**Morph map**
19. Given the booted application, Then `Relation::morphMap()` equals the map in §2.6 and `Relation::requiresMorphMap()` is true.
20. Given a `FieldAssignment` created for a `ContentType`, Then the stored `owner_type` is `content_type`; Given an owner model not in the map, Then `ClassMorphViolationException` is thrown.

**Seeders**
21. Given `migrate:fresh --seed`, Then there is one default active `en` language, 4 content types, 5 media types, 3 fields with the assignments in §4.4, and exactly one `site_settings` row.
22. Given the seeders run twice, Then row counts are unchanged.
23. Given production with `ADMIN_PASSWORD` unset and no admin, When `AdminUserSeeder` runs, Then it throws; Given an admin already exists, Then no second admin is created.
24. Given the codebase, Then no migration, seeder or command references legacy names (`phsite_`, `c_titles`, `c_metadata`, `s_users`) (static grep test).
