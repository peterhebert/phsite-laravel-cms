# Spec 07 – Stack & Decisions

Status: **Source of truth** for all later specs (`01-database-schema.md` onward). Wins on conflict.

---

## 1. Settled Decisions (Final)

| # | Topic | Decision | Source |
|---|---|---|---|
| 1 | **Framework** | **Laravel 13**, PHP 8.3+ (target 8.4). Pest, Laravel Pint, Larastan. | (final) |
| 2 | **Admin UI** | **Filament** (`app/Filament/Resources`) for all back-office management. | (final, closes `07` §7.1) |
| 3 | **Public frontend** | **Blade** themes in `resources/views/themes/{name}` + **Tailwind CSS** + **Alpine.js**. No Inertia/SPA. | (final) |
| 4 | **Single site** | No `sites` table, no `site_id`, no `site_user`. One `site_settings` row. | (07) §1 |
| 5 | **Locales** | 2-letter ISO 639-1 codes (`en`, `fr`). Default locale unprefixed; others `/{locale}/...`. Language names from `symfony/intl`. | (07) §1 |
| 6 | **Roles** | `users.role` backed enum `Role` (`Admin`, `Editor`), Gates + Policies, no permissions package. | (07) §3 |
| 7 | **No data migration** | Legacy data discarded. No ETL, no legacy-to-new mapping tables. Starter data via idempotent seeders. | (07) §9, `.clinerules` §1 |
| 8 | **Custom fields** | Definitions and assignments in tables; **values stored as JSON columns on owning records**. No EAV `field_values` table. | (07) §5 |
| 9 | **Component pages** | `content_blocks` JSON column on `content_translations`, edited with Filament `Forms\Components\Builder`, rendered with Blade components `resources/views/components/blocks/<type>.blade.php`. | `.clinerules` §3 |
| 10 | **Tags** | Real `tags` table + `content_tag` pivot (not JSON, not CSV keywords). | (final, closes `07` §7.3) |
| 11 | **Publish state** | **Per translation**: `status`, `published_at`, `expires_at` on `content_translations`. Structure (type, parent, position, nav flag, author) on `contents`. | (final, closes `07` §7.4) |
| 12 | **Blog URLs** | **Configurable permalink structures** in admin UI (date, taxonomy, custom). Default: `/blog/entry-slug` (no date segment). Admin can enable/disable date segments and taxonomy prefixes per content type. | (final, closes `05` §6 Q3) |
| 13 | **Rich text** | Sanitised on save with `stevebauman/purify`; printed raw only from sanitised fields. | (07) §2 |
| 14 | **Media** | Own `media` table + `intervention/image-laravel`; not `spatie/laravel-medialibrary`. | (07) §2 |
| 15 | **Revisions** | Out of Phase 1. No `content_revisions` table until requested. | `07` §7.5 (deferred) |
| 16 | **Themes** | One bundled theme (`default`) in Phase 1, structured so more can be added. | `07` §7.6 (deferred) |
| 17 | **Local dev** | Zero-container baseline (PHP + SQLite, `composer run dev`) **or** Lando container (`.lando.yml` config). CI on MySQL 8; Docker/DDEV optional. | `07` §8 |
| 18 | **Search** | Database `LIKE`/FULLTEXT with bound parameters; Scout only if needed later. | (07) §2 |
| 19 | **Package policy** | Laravel built-ins first, then first-party, then small well-maintained packages (Spatie, Intervention); minimal dependency trees. | (07) §4 |
| 20 | **Auth starter kit** | Laravel Breeze (or current official kit). | (07) §2 |
| 21 | **Filesystem** | Disks: `media`, `cache`; queue: database driver; mail: configured per env. | (07) §2 |
| 22 | **Pint** | `vendor/bin/pint --format agent` in CI; `--test` for pre-commit. | (final) |
| 23 | **PHPStan** | `larastan/larastan` in CI; baseline generated after first run. | (final) |
| 24 | **CI** | GitHub Actions: Pint, PHPStan, Pest on SQLite and MySQL 8. | (final) |
| 25 | **Database** | MySQL 8 (InnoDB, `utf8mb4`) for production; SQLite allowed for quick local start. | (final) |

---

## 2. Open Decisions (Owner Input Needed)

| # | Topic | Options | Default/Recommendation | Notes |
|---|---|---|---|---|
| 26 | **Rich-text editor** | - Filament built-in rich text editor<br>- Quill + custom media picker<br>- TinyMCE + Filament media picker | **Filament built-in rich text editor** (recommended) | Filament provides integrated rich-text with media picker UX; Quill is alternative if more customization needed |
| 27 | **Local dev baseline** | - Zero-container (PHP + SQLite)<br>- Laravel Sail<br>- DDEV<br>- Herd/WSL | **Zero-container** (recommended for Linux dev) | Zero-container: `composer run dev` starts PHP built-in server + SQLite |
| 28 | **Tags implementation** | - Real `tags` table + pivot (chosen)<br>- JSON column on contents<br>- CSV keywords | **Real `tags` table + pivot** (already chosen in decision #10) | No change needed - decision already finalized |
| 29 | **Per-translation publish status** | - Yes (chosen)<br>- No (single status on contents) | **Yes** (already chosen in decision #11) | No change needed - decision already finalized |
| 30 | **Revisions implementation** | - Add `content_revisions` table later<br>- Keep deferred indefinitely | **Deferred** (decision #15) | Add when needed; schema already planned in `01-database-schema.md` |
| 31 | **Theme scope** | - One bundled theme only<br>- Pluggable themes from start | **One bundled theme** (`default`) | Structured for extensibility (decision #16) |
| 32 | **Minimum PHP/Laravel versions** | - PHP 8.2 + Laravel 10<br>- PHP 8.3 + Laravel 11<br>- PHP 8.4 + Laravel 13 (chosen) | **PHP 8.4 + Laravel 13** | Aligns with composer.json and CI |
| 33 | **Owner questions from `05` §6** | - Rich-text + media picker details<br>- Non-admin permissions<br>- Upload workflow | **To be decided with owner** | Documented in Master Plan §1 "Still open" |
| 34 | **Owner questions from `04` §9** | - Custom field validation edge cases<br>- Value list design | **To be decided with owner** | Review during Phase 3 implementation |
| 35 | **Permalink structure configurability** | - Date-based URLs (`/blog/2026/05/entry-slug`)<br>- Taxonomy prefixes (`/blog/tag/entry-slug`)<br>- Custom per content type | **Configurable in admin UI** (decision #12) | Admin can enable/disable date segments and taxonomy prefixes per content type |

---

## 3. Package Dependencies (Per `07` §2 & `composer.json`)

### Core Packages (Installed)

| Package | Version | Purpose |
|---------|---------|---------|
| `laravel/framework` | `^13.17` | Laravel 13 |
| `filament/filament` | `^5.12` | Admin UI |
| `symfony/intl` | `^8.1` | Locale names, validation |
| `spatie/laravel-translatable` | `^6.15` | Translatable models |
| `intervention/image-laravel` | `^4.1` | Image manipulation |
| `stevebauman/purify` | `^6.3` | HTML sanitisation |
| `spatie/laravel-feed` | `^6.0` | RSS/Atom feeds |
| `laravel/breeze` | `^2.0` | Auth starter kit |

### Dev Packages

| Package | Version | Purpose |
|---------|---------|---------|
| `pestphp/pest` | `^5.3` | Testing |
| `pestphp/pest-plugin-laravel` | `^5.0` | Pest Laravel plugin |
| `laravel/pint` | `^1.27` | Code style |
| `larastan/larastan` | `^3.15` | Static analysis |
| `nunomaduro/collision` | `^8.6` | Better error messages |
| `mockery/mockery` | `^1.6` | Mocking |
| `fakerphp/faker` | `^1.23` | Test data |

---

## 4. Architectural Conventions

### 4.1 Directory Structure (Per `00-architecture-and-stack.md` §3)

```
app/
  Actions/               single-purpose action classes
  Enums/                 Role, FieldType, PublishStatus
  Filament/Resources/    All Filament Resources
  Filament/Pages/        Custom pages
  Http/Controllers/      Public controllers
  Http/Requests/         Form requests
  Models/
  Policies/              ContentPolicy, MediaPolicy, etc.
  Services/              SiteSettings, NavTree, PathParser
database/{migrations,factories,seeders}
resources/views/themes/{name}/   Blade themes
resources/views/components/blocks/ <type>.blade.php
lang/{locale}/                           cms.php, ui.php
specs/                                       This directory
```

### 4.2 Eloquent Morph Map (Mandatory)

Register once in `AppServiceProvider::boot()`:

```php
use Illuminate\Support\Facades\Relation;

Relation::enforceMorphMap([
    'content' => Content::class,
    'content_translation' => ContentTranslation::class,
    'content_type' => ContentType::class,
    'media' => Media::class,
    'media_type' => MediaType::class,
    'user' => User::class,
    'site' => SiteSettings::class,
]);
```

### 4.3 Visibility Definition

`ContentTranslation::scopePublished()` is the **only** definition of "publicly visible". Every public surface must use it.

### 4.4 Locale Columns

`char(2)` with FK to `languages.code`. Never `lang_ISO_639_3` or 3-letter codes.

### 4.5 Tag Implementation

- `tags` table: `id`, `slug`, `type`, `is_active`
- `content_tag` pivot: `content_id`, `content_translation_id`, `tag_id`
- `tags.name` is translatable via `spatie/laravel-translatable`
- `/tag/{slug}` and search use pivot + published translations only

### 4.6 Custom Field Values

Stored as JSON objects keyed by field `handle`:

- On `contents`: language-neutral values
- On `content_translations`: translatable values
- Multi-select: JSON array (not pipe-separated)
- `fields.handle`: unique, `^[a-z][a-z0-9_]*$`, not a reserved view key
- Validated from `fields.rules` + `field_assignments.required` (never request-supplied)

### 4.7 Publishing Rules (Per Translation)

Public when: `status = published` AND (`published_at` null or `<= now()`) AND (`expires_at` null or `> now()`)

### 4.8 Slug/Path Generation

- `Str::slug($title, '-', $locale)`;
- Sibling collision: append `-2`, `-3`, etc.
- `path` = ancestor slugs + own slug in same locale
- Renaming/re-parenting rewrites paths + writes `content_redirects` in one transaction
- Parent lacking translation in locale: validation error, never loop

### 4.9 Deletion Rules

- Soft-delete content in transaction
- Block delete (or re-parent children) when children exist
- Never leave orphans

### 4.10 Security Rules

- CSRF on all state changes
- Bound parameters only (never concatenate SQL)
- No state-changing GET requests
- Authorisation on every admin, media, and file-browser endpoint
- Upload: MIME/extension/size validation
- Rate limiting on upload/search endpoints
- Secure cookies, HTTPS, security headers

---

## 5. Seeders Order (Per `04` §4.3)

`DatabaseSeeder` calls seeders in this order:

1. `LanguageSeeder` - default language from `config('app.locale')` (`en`), `is_default`, `is_active`
2. `SiteSettingsSeeder` - single `site_settings` row (theme, timezone, default locale, paging, image sizes, site title)
3. `ContentTypeSeeder` - four legacy types (static page, blog entry, blog, gallery) with flags and templates
4. `MediaTypeSeeder` - categories (image, audio, video, text, application)
5. `FieldSeeder` - starter custom fields (Body, Description, Copyright) and assignments to types
6. `AdminUserSeeder` - first admin from `.env` (`ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`); no hard-coded credentials; skip if any admin exists; fail loudly in production if password is unset
7. `DemoContentSeeder` (local/testing only): a few pages, a blog and a gallery with sample media

**Local-only seeders** (run only when `app()->isLocal() || app()->runningUnitTests()`):

- `DemoContentSeeder`
- Any development-only data

All seeders are **idempotent** (`updateOrCreate` on natural keys). Safe to re-run in production.

---

## 6. Quality Gates (CI)

| Tool | Command | Purpose |
|------|---------|---------|
| **Pint** | `vendor/bin/pint --format agent` | Code style fix; `--test` for pre-commit |
| **PHPStan** | `vendor/bin/larastan` | Static analysis; generate baseline after first run |
| **Pest** | `vendor/bin/pest` | Test suite on SQLite (unit) and MySQL 8 (feature) |
| **GitHub Actions** | `.github/workflows/ci.yml` | Runs all three on every PR |

**CI Workflow** (`.github/workflows/ci.yml`):

```yaml
jobs:
  quality:
    runs-on: ubuntu-latest
    steps:
      - Checkout
      - Set up PHP (8.4, required extensions)
      - Cache Composer dependencies
      - Install dependencies (`composer install`)
      - Prepare environment (`cp .env.example .env`, `php artisan key:generate`)
      - Pint (`vendor/bin/pint --test`)
      - PHPStan (`vendor/bin/larastan`)
      - Pest (`vendor/bin/pest`)
```

---

## 7. Overrides of Older Investigation Files

When implementing from `01`–`06g`, apply these corrections:

- Ignore every mention of `site_id`, `sites`, `site_user`, `site_languages`, and the `author` role.
- Ignore 3-letter (`eng`, `fra`) URL prefixes and `lang_ISO_639_3` columns; use 2-letter `locale`.
- Ignore `field_values` (EAV) in `04` §8.2.
- In `05` §5.2 ignore `content_translations.keywords_legacy`, `content_revisions`, and `contents.status/published_at/expires_at` (replaced by decisions 10, 11, 15).
- Ignore all "Data migration" sections.
- `05` §1.5 / §3.2 date URL segment and `date` parse rule are dropped.
- Per-translation publishing is resolved: **per translation** (decision #11).
- No legacy ETL or mapping tables.

---

## 8. Reference Files

| File | Purpose |
|------|---------|
| `00-architecture-and-stack.md` | Full architectural conventions and DDL summary |
| `01-database-schema.md` | Complete DDL, casts, relationships |
| `02-auth-users-settings.md` | Auth, roles, languages, site settings |
| `03-custom-fields-and-blocks.md` | Custom field engine design |
| `04-content-and-routing.md` | Content CRUD, publishing, URLs |
| `05-media-engine.md` | Media library, uploads, thumbnails |
| `06-feeds-search-and-hardening.md` | Feeds, search, security checklist |
| `00-MASTER-PLAN.md` | Overall project plan and phase index |
| `composer.json` | Package versions and scripts |
| `.github/workflows/ci.yml` | CI configuration |

---

**Document generated:** 2026-12-04  
**Source of truth for conflicts:** `07-stack-and-decisions.md` wins over all earlier specs  
**Next step:** Review Phase 06 specs and update with security/feeds details