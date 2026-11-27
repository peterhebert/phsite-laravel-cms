# 07 – Rebuild Decisions, Stack & Package Choices

This file **supersedes** any conflicting statement in `02`–`06g`. Those files describe the legacy system and an earlier, more general Laravel sketch; where they mention `site_id`, `sites`, `site_user`, `site_languages`, 3-letter URL prefixes, or an `author` role, follow this file instead. Index: `00-MASTER-PLAN.md`.

Goal: **equivalent functionality, built the modern Laravel way, with as little custom machinery as possible.** Open-source, general-purpose CMS; local dev must work on Linux, macOS and Windows (WSL).

## 1. Decisions (settled)

| Topic | Decision |
|---|---|
| Multi-site | **Not supported.** No `sites` table, no `site_id` anywhere, no `site_user`. |
| Site settings | One row in a `site_settings` table (typed Eloquent model, cached), not a settings framework. See §4. |
| URL language prefix | **2-letter** (`/fr/...`). Default locale has no prefix. Locale codes are ISO 639-1 (`en`, `fr`). No legacy URL redirects (no content is migrated). |
| Roles | **Two only: `admin` and `editor`**, a backed enum column `users.role`. No permissions package. See §3. |
| Languages | Reference data from `symfony/intl`; DB stores only the languages in use (`languages` table, no `site_id`). |
| Existing data | **Nothing is migrated.** The legacy site was a test site. Defaults are created by Laravel seeders (§9). |
| Complexity | Prefer plain Eloquent + first-party Laravel features over custom engines (see §5). |

## 2. Package policy

Prefer, in order: (1) Laravel built-ins, (2) first-party Laravel packages, (3) widely used Spatie/Intervention-class packages with few dependencies, (4) own code. Every package must support the current Laravel release, be actively maintained, and be configurable without a build step. Check `composer why` / dependency count before adding one.

Checked on Packagist (Nov 2026): the packages below declare support for Laravel 12 and 13 and had recent releases. Confirm the current Laravel/PHP version when starting the project (the framework metadata fetch failed, so it is not verified here).

| Need | Choice | Notes |
|---|---|---|
| Language names/codes | `symfony/intl` | Replaces the 6,855-row `ISO_639_LANG` table. |
| Translatable labels (field, type, list, site title) | `spatie/laravel-translatable` | JSON column per attribute, `getTranslation()` with fallback. Latest major needs PHP ^8.4; older majors support older PHP, so pick by PHP baseline. |
| Image resizing | `intervention/image-laravel` | v4 needs PHP ^8.3; 1.5.x (Image v3) supports ^8.1. GD is enough; Imagick optional. |
| Drag-and-drop ordering | `spatie/eloquent-sortable` | Or hand-written `position` update; only 5 deps-free lines of logic, so optional. |
| RSS/Atom feeds | `spatie/laravel-feed` | Needs only Laravel components. Atom and RSS both available; verify per-locale feeds fit (see §6). |
| HTML sanitising for rich text | `stevebauman/purify` | Wraps `ezyang/htmlpurifier`. Sanitise on save. |
| Search | Start with the database (`LIKE` / MySQL FULLTEXT, bound parameters); add `laravel/scout` with the `database` or Meilisearch driver only if needed | Legacy data volume is tiny. |
| Auth scaffolding | Laravel Breeze (Blade) or the current official starter kit | Login, reset, profile. Avoids Fortify/Jetstream weight. |
| Roles/permissions | **None** (enum + Gates/Policies) | `spatie/laravel-permission` is deliberately not used: two fixed roles. |
| Media attached to models | **Own `media` table**, not `spatie/laravel-medialibrary` | Legacy is a browsable folder library with directory sync and many-to-many attachment. Medialibrary ties files to one owning model and would fight that. Revisit if the design changes. |
| Admin UI | Decision pending (§7): custom Blade + Livewire/Alpine, or Filament | Filament 5 is current but pulls many `filament/*` sub-packages. |
| Rich-text editor | Trix (ships with Laravel ecosystem), TipTap or TinyMCE | Pick one; must integrate the media picker. |
| Tests | Pest | Or PHPUnit. |
| Code quality | Laravel Pint, Larastan | Dev only. |
| Debugging | Laravel Telescope or Debugbar | Dev only. |

## 3. Roles (simple)

- `users.role` = `Role` enum: `Admin`, `Editor`. Default `Editor`.
- **Editor**: create/edit/delete content, attach media, manage the media library, edit own profile.
- **Admin**: everything an editor can, plus users, languages, site settings, content types, media types, custom fields, value lists.
- Implementation: `Gate::define('manage-users' | 'manage-settings' | 'manage-structure', fn (User $u) => $u->role === Role::Admin)`; `ContentPolicy`/`MediaPolicy` allow both roles; route middleware `can:`.
- The first admin is created by a seeder from `.env` values (§9).
- Guard rails: cannot demote or delete the last admin; users cannot change their own role.
- Legacy `author` role from `06g` is dropped. Adding roles later means turning the enum into a permissions package; nothing else changes.

## 4. Settings (single site)

`site_settings` has exactly one row: `theme`, `timezone`, `default_locale`, `home_content_id` (nullable FK), `default_content_type_id`, `posts_per_page`, `thumbs_per_page`, `image_sizes` (JSON), `webmaster_id`/`editor_id` (nullable user FKs), translatable `title`, `subtitle`, `keywords` (spatie translatable JSON), `fields` (JSON for site metadata custom fields). Accessed through `SiteSettings::get()` (cached, flushed on save). `spatie/laravel-settings` is the alternative if a typed settings API is preferred.

## 5. Simplifications vs the legacy design

| Legacy / earlier sketch | Simpler modern approach |
|---|---|
| EAV `c_metadata` -> `field_definitions + field_assignments + field_values` rows | Keep field **definitions** and **assignments** in tables (admins create fields in the UI), but store **values as JSON**: `contents.fields` (language-neutral) and `content_translations.fields` (translatable). Same on `media`. Removes one polymorphic table and the per-field join. |
| `s_labels` scope/rel_id table | `spatie/laravel-translatable` JSON `label` columns. |
| Pipe-delimited multi-values / validation strings | JSON arrays and JSON rule objects mapped to Laravel rules. |
| `site_languages` per site + `languages` seed table | Single `languages` table (`code`, `is_default`, `is_active`, `position`); names from `symfony/intl`. |
| Keywords CSV | `tags` + pivot, or JSON array; decide with the owner (search by tag needs the pivot). |
| Custom parser + 5 inverted type flags | `content_types` with positive flags and a Blade template per type (`05` §5.1). |
| Rebuilt URLs on every request | Materialised `path` per translation (`05` §5.2). |
| Theme folder with `_theme_info` text file | Blade views in `resources/views/themes/{name}` + optional `theme.json`. Start with one built-in theme. |
| Installer controller | `php artisan` commands / standard `.env` setup; no web installer. |
| Custom thumbnail cache | Intervention on-demand conversion, cached on disk, `media:clear-cache` command. |
| Directory-scan side effects | Explicit `media:sync` command and admin button. |

Keep unchanged (equivalent functionality): nested pages, 4 content types, publish/expiry dates, multilingual content, custom fields on content/media/users/site, media library with EXIF/IPTC and external media, attachments/galleries, RSS/Atom, search, themes.

## 6. Items to verify when building
- `spatie/laravel-feed` item/feed per locale and per content type (needs a feed config per locale or a custom route using its response helpers).
- Which `spatie/laravel-translatable` major matches the chosen PHP version.
- Whether JSON-stored field values meet search needs (MySQL JSON search vs a search table); legacy searched `c_metadata.value` with FULLTEXT.
- Locale codes without a 2-letter ISO 639-1 code (seeded default is `en`).

## 7. Open decisions
1. **Admin UI**: Filament (fastest, bigger dependency tree) vs custom Blade + Livewire/Alpine (smaller, more code). Recommendation to evaluate first: build the field engine and media picker requirements against both before choosing.
2. **Rich-text editor** and image-picker integration.
3. **Tags**: table vs JSON.
4. **Per-translation publish status** (`05` open question 1).
5. **Revisions**: legacy has none; add `content_revisions` only if wanted.
6. **Theme system scope**: single bundled theme vs pluggable themes.
7. **Minimum PHP/Laravel versions** for the open-source release.

## 8. Local development options (undecided)

Criteria: cross-platform (Linux, macOS, Windows via WSL), few moving parts, Laravel-aware.

| Option | Pros | Cons |
|---|---|---|
| **Zero-container baseline**: PHP + Composer + SQLite, `composer run dev` (the default Laravel script) | Nothing to install beyond PHP; fastest start; good for contributors | Production DB is MySQL; test against it in CI |
| **Laravel Sail** | Official, Docker only, Linux/macOS/WSL, bundled MySQL/Redis/Meilisearch | Docker required; slower file I/O on macOS |
| **Laravel Herd** | Very easy, native | macOS and Windows only (no Linux); closed-source app |
| **DDEV** | Docker, cross-platform, well maintained, good docs | Docker required; not Laravel-only |
| **Lando** (current) | Already used by the owner | Docker required; more config to write |

Suggestion: document the zero-container SQLite path as the default in the README, commit a Sail (or DDEV) config for MySQL parity, and run CI on MySQL. Owner may keep using Lando locally.

## 9. Seeders (replace data migration)

No legacy data is imported. `php artisan migrate --seed` must produce a working, empty site. Seeders are idempotent. Full checklist: `00-MASTER-PLAN.md` Phase 10.

| Seeder | Creates | Runs |
|---|---|---|
| `LanguageSeeder` | default language `en` | always |
| `SiteSettingsSeeder` | the single `site_settings` row, image sizes, paging, theme, timezone | always |
| `ContentTypeSeeder` | static page, blog entry, blog, gallery | always |
| `MediaTypeSeeder` | image, audio, video, text, application | always |
| `FieldSeeder` | starter fields (Body, Description, Copyright) and assignments | always |
| `AdminUserSeeder` | first admin from `ADMIN_NAME`/`ADMIN_EMAIL`/`ADMIN_PASSWORD` in `.env` | always; no hard-coded credentials; skip if an admin exists |
| `DemoContentSeeder` | sample pages, blog, gallery | local/testing only |

Notes: defaults come from the legacy installer and live settings (see `05` §1.2 and `06d`); keep them in config or seeder arrays so they are easy to change. Never commit real credentials; the legacy test credentials in `.clinerules` are not reused.
