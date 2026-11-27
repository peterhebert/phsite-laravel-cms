# 01 – Database & Models (Phase 1)

Implements `specs/01-database-schema.md` plus the amendments from spec 05 §2.1 (`media.focal_x/focal_y`, preset-object `site_settings.image_sizes`), spec 06 §2.1 (`content_translations.search_text`), spec 04 §1.4 (`PublicationState`) and `content_types.has_blocks`.
Built with strict TDD (Red → Green → Refactor); every command runs through Lando.

## 0. Packages & environment

- `lando start` (containers already up), PHP 8.5, Laravel 13.
- Installed with `lando composer require spatie/laravel-translatable symfony/intl` (translatable ^6.15, intl ^8.1).
- Baseline verified green before any change: `lando php artisan test`, `lando ./vendor/bin/pint --test`, `lando ./vendor/bin/phpstan analyse` (Larastan level 5, paths `app`, `database`, `routes`).
- Added `tests/Pest.php`: Feature tests use `TestCase` + `RefreshDatabase`; Unit tests use `TestCase`.
- Tests run on in-memory SQLite (`phpunit.xml`); the local `.env` uses MySQL.

Day-to-day commands:

```
lando php artisan test --compact
lando ./vendor/bin/pint --format agent
lando ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress
```

## Slice A – Enums & morph map

**What & why.** Backed enums give type-safe values for columns that are plain strings in the DB. `Relation::enforceMorphMap()` makes polymorphic `owner_type` columns store stable aliases instead of class names (an unmapped model throws `ClassMorphViolationException`).

**Key files**
- `app/Enums/Role.php` (`admin`, `editor`), `PublishStatus.php` (`draft`, `published`), `FieldType.php` (`text`, `textarea`, `richtext`, `list`, `media`, `directory`), `PublicationState.php` (`draft`, `scheduled`, `live`, `expired`; derived, never stored).
- `app/Providers/AppServiceProvider.php::boot()` – the only place the morph map is registered (7 aliases from spec 00 §2).
- Tests: `tests/Unit/EnumsTest.php`, `tests/Feature/MorphMapTest.php`.

**Extension point.** Add a new owner alias only in `AppServiceProvider::boot()`; aliases are permanent stored identifiers.

## Slice B – Migrations

**What & why.** 13 migrations (timestamps `2026_01_01_0000NN`) create the 17 Phase 1 tables in dependency order. Every FK declares its delete behaviour explicitly. `down()` drops in reverse order.

| # | File | Notes |
|---|---|---|
| 01 | `create_languages_table` | `code char(2)` unique |
| 02 | `add_cms_columns_to_users_table` | `role` (default `editor`, indexed), `locale` FK, `timezone`, `fields` |
| 03 | `create_content_types_table` | includes `has_blocks` (default false) |
| 04 | `create_media_types_table` | |
| 05 | `create_option_lists_tables` | lists + items |
| 06 | `create_fields_tables` | `fields.option_list_id` is `restrictOnDelete` |
| 07 | `create_contents_table` | soft deletes; **no** status/published_at/expires_at |
| 08 | `create_content_translations_table` | includes `search_text` mediumText (spec 06 §2.1); on MySQL/MariaDB also adds FULLTEXT `content_translations_search_ft` (title, subtitle, meta_description, search_text) |
| 09 | `create_content_redirects_table` | |
| 10 | `create_tags_tables` | tags + `content_tag` composite PK |
| 11 | `create_media_tables` | `focal_x/focal_y decimal(4,3)` default `0.500` |
| 12 | `create_content_media_table` | |
| 13 | `create_site_settings_table` | `image_sizes` JSON (preset objects; no DDL difference) |

**Deviation (documented).** Spec 06 describes `search_text` as a separate "add column" migration, but spec 05 §2.1 edits focal columns "in the existing migration". For a greenfield project with no deployed data, `search_text` and its FULLTEXT index are folded into migration 08 to keep exactly the 13 migrations the task requires. `down()` just drops the table (which drops the index).

**Tests**
- `tests/Feature/Database/SchemaTest.php` – 17 tables, expected columns, `field_values`/`content_revisions` absent, no publish columns on `contents`, full rollback + re-migrate.
- `tests/Feature/Database/ConstraintsTest.php` – spec 01 §5 scenarios 3–8 (unique `(locale,path)`, unique `(content_id,locale)`, locale FK, restrict parent delete, `home_content_id` nulled, pivot PK + cascade, unique field assignment) plus option-list restrict, focal/`has_blocks`/role defaults, unique `(disk,path)`.

Note: FULLTEXT and key-length behaviour only apply on MySQL; the test suite runs on SQLite. CI on MySQL 8 is the place to verify them.

## Slice C – Eloquent models & factories

**What & why.** One model per table (15 + `User` updates), all `declare(strict_types=1)`, with explicit mass-assignment lists (Laravel 13 `#[Fillable]` attribute), a `casts()` method and typed relation generics for Larastan. Translatable labels use `spatie/laravel-translatable` (`HasTranslations`, `public array $translatable`); fallback is `config('app.fallback_locale')`.

**Key files (`app/Models`)**
- `Language` – scopes `active()` (ordered by position) / `default()`; `name(?string $inLocale)` via `Symfony\Component\Intl\Languages`.
- `User` – `role` cast to `Role`, **not** mass-assignable; `isAdmin()`, `contents()`, `language()`.
- `ContentType`, `MediaType`, `OptionList`, `OptionListItem`, `Field`, `FieldAssignment` – definitions. `Field::validationRules(bool $required, ?string $attribute = null)` rebuilds Laravel rules from the JSON definition (text/textarea/richtext/list/media/directory plus `rules.data_type`); `FieldAssignment::forOwner()` is ordered by `position` and `owner()` is a `MorphTo` using the enforced morph map.
- `Content` – soft deletes; `type`, `parent`, `children` (ordered), `author`, `translations`, `translation($locale)`, `tags`, `media` (ordered pivot), `redirects`, `scopePublishedIn($locale)`.
- `ContentTranslation` – **`scopePublished(?CarbonInterface $at)`** is the only definition of public visibility (`published_at` inclusive, `expires_at` exclusive, drafts never). `isPublished()` and `publicationState()` (`PublicationState`) are derived from the same columns; tests assert all three agree on the 8 spec cases. `search_text` is `#[Hidden]` and not fillable.
- `Media` – soft deletes; `focal_x`/`focal_y` accessors expose floats rounded to 3 decimals; `MediaTranslation`, `Tag` (route key `slug`), `ContentRedirect`.
- `SiteSettings` – `get()` is `Cache::rememberForever('site_settings')` around `firstOrCreate(['id' => 1])`; the cache is flushed on `saved`/`deleted`. `defaultImageSizes()` holds the preset-object defaults (thumb crop 120×120, small 255, medium 480, large 795).

**Factories (`database/factories`)** for Language, User (`admin()`, `editor()`), ContentType, MediaType, OptionList, OptionListItem, Field, FieldAssignment (`forOwner()`), Content, ContentTranslation (`published()`, `draft()`, `scheduled()`, `expired()`), Tag, Media, MediaTranslation.

**Notes**
- Not yet built (belong to later specs): `HasCustomFields` trait (spec 03), the `search_text` saving hook (spec 06), Filament-side use of `has_blocks`.
- `ContentRedirect`/`ContentTranslation` have no `HasTranslations`: their strings are per-row, not JSON.
- A fresh `SiteSettings::get()` in an empty DB needs a `languages` row (FK on `default_locale`); in tests create the language first.

**Tests:** `tests/Feature/Models/PublishedScopeTest.php`, `UserLanguageFieldTest.php`, `ContentMediaSiteTest.php`.

## Slice D – Idempotent seeders

**What & why.** Starter structure is created by seeders only (no legacy import). Every seeder uses `firstOrCreate` on its natural key, so a second or third `db:seed` changes no row count or id and never overwrites edited values (site settings, field labels, image presets).

**Key files (`database/seeders`, run in this order by `DatabaseSeeder`)**
1. `LanguageSeeder` – `config('app.locale')` as default, active, position 1.
2. `SiteSettingsSeeder` – row `id = 1`: theme `default`, UTC, posts 10, thumbs 30, `image_sizes` = `SiteSettings::defaultImageSizes()`, title `{locale: app.name}`.
3. `ContentTypeSeeder` – `static_page` (`has_blocks = true`), `blog`, `gallery` (`is_index`), `blog_entry` (`parent_type_id = blog`, in feed, on home); templates `content.<handle>`; sets `default_content_type_id` once.
4. `MediaTypeSeeder` – image, audio, video, text, application.
5. `OptionListSeeder` – `link_style` (`primary`, `secondary`).
6. `FieldSeeder` – `body` (richtext), `description`, `copyright` (text); `body` + `description` → all four content types, `copyright` → `site`/1 (required).
7. `AdminUserSeeder` – reads `config('cms.admin')` (`ADMIN_NAME/EMAIL/PASSWORD`, new `config/cms.php`); skips when any Admin exists; with no password it throws `RuntimeException` in production and prints a notice elsewhere.
8. `DemoContentSeeder` – only when `app()->isLocal() || app()->runningUnitTests()`: home, about/team, blog with first / scheduled / expired / bilingual (draft `fr`) entries, gallery, a `blocks-demo` page with a `hero` block containing `Lorem demonstrationem`, tag `demo` on two items, one attached image, and `webmaster_id`/`editor_id`. Idempotent on `(locale, path)`.

**Gotchas**
- `Field` has a real `translatable` column, which collides with spatie's `public array $translatable` property. `Field` therefore declares its translated attributes with the `#[Translatable(['label'])]` attribute instead.
- `php artisan db:seed` refuses to run in production without `--force`; the production-guard test calls `AdminUserSeeder` directly.
- Nothing outside `config/` calls `env()`.

**Tests:** `tests/Feature/Seeders/BaseSeedersTest.php`, `AdminUserSeederTest.php` (includes the no-legacy-names grep), `DemoContentSeederTest.php`.

## Verification (end of Phase 1 data layer)
- `lando php artisan test` → 78 passed.
- `lando ./vendor/bin/pint --test` and `lando ./vendor/bin/phpstan analyse` (level 5) → clean.
- Manually on MySQL: `migrate:fresh --seed`, `db:seed` twice more, `migrate:rollback` + `migrate` all succeed; the FULLTEXT index `content_translations_search_ft` exists.

## Known follow-ups (other specs)
- `HasCustomFields` trait, `SaveCustomFieldValues`, `AssignFieldToOwner` (spec 03).
- `search_text` population hook, `BuildSearchText` and `cms:search-reindex` (spec 06).
- Spec 06's extra `cms.php` keys (`search`, `feed`, …) and spec 04's `reserved_slugs`.
- `SetDefaultLanguage` and the other Actions named in spec 01 §4.2.
