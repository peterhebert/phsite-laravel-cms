# Spec 00 – Architecture & Stack

Status: Draft for implementation (Phase 0 foundation; cross-cutting rules for all later specs).
Sources: `.clinerules`, `docs/investigation/00-MASTER-PLAN.md`, `07-stack-and-decisions.md` (wins on conflict), `02-database.md`, `04-custom-fields.md`, `05-content-and-routing.md` (all read-only).

---

## 1. Scope & Resolved Decisions

### 1.1 Scope
This spec fixes the stack, architectural conventions and content model that every later spec (`01-database-schema.md` onward) must follow. It contains no feature-level behaviour beyond what is needed to constrain those specs.

### 1.2 Resolved decisions

Rows marked **(07)** come from `07-stack-and-decisions.md`. Rows marked **(final)** close items that `07` §7 / `00-MASTER-PLAN.md` §1 listed as open; they are finalised for this project and supersede the "open" status.

| # | Topic | Decision | Source |
|---|---|---|---|
| 1 | Framework | **Laravel 13**, PHP 8.3+ (target 8.4). Pest, Laravel Pint, Larastan. | `.clinerules`, (final) |
| 2 | Admin UI | **Filament** (`app/Filament/Resources`) for all back-office management. | (final, closes `07` §7.1) |
| 3 | Public frontend | **Blade** themes in `resources/views/themes/{name}` + **Tailwind CSS** + **Alpine.js**. No Inertia/SPA. | (final) |
| 4 | Single site | No `sites` table, no `site_id`, no `site_user`. One `site_settings` row. | (07) §1 |
| 5 | Locales | 2-letter ISO 639-1 codes (`en`, `fr`). Default locale unprefixed; others `/{locale}/...`. Language names from `symfony/intl`. | (07) §1 |
| 6 | Roles | `users.role` backed enum `Role` (`Admin`, `Editor`), Gates + Policies, no permissions package. | (07) §3 |
| 7 | No data migration | Legacy data discarded. No ETL, no legacy-to-new mapping tables. Starter data via idempotent seeders. | (07) §9, `.clinerules` §1 |
| 8 | Custom fields | Definitions and assignments in tables; **values stored as JSON columns on owning records**. No EAV `field_values` table. | (07) §5 |
| 9 | Component pages | `content_blocks` JSON column on `content_translations`, edited with Filament `Forms\Components\Builder`, rendered with Blade components `resources/views/components/blocks/<type>.blade.php`. | `.clinerules` §3 |
| 10 | Tags | Real `tags` table + `content_tag` pivot (not JSON, not CSV keywords). | (final, closes `07` §7.3) |
| 11 | Publish state | **Per translation**: `status`, `published_at`, `expires_at` on `content_translations`. Structure (type, parent, position, nav flag, author) on `contents`. | (final, closes `07` §7.4) |
| 12 | Blog URLs | **No date segment** in blog URLs (`/blog/entry-slug`, never `/blog/2010-05-02/entry-slug`); no `/2010`, `/2010-05` date filters. | (final, closes `05` §6 Q3) |
| 13 | Rich text | Sanitised on save with `stevebauman/purify`; printed raw only from sanitised fields. | (07) §2 |
| 14 | Media | Own `media` table + `intervention/image-laravel`; not `spatie/laravel-medialibrary`. | (07) §2 |
| 15 | Revisions | Out of Phase 1. No `content_revisions` table until requested. | `07` §7.5 (deferred) |
| 16 | Themes | One bundled theme (`default`) in Phase 1, structured so more can be added. | `07` §7.6 (deferred) |
| 17 | Local dev | Zero-container baseline (PHP + SQLite, `composer run dev`); CI on MySQL 8; Sail/DDEV optional. | `07` §8 |
| 18 | Search | Database `LIKE`/FULLTEXT with bound parameters; Scout only if needed later. | (07) §2 |

### 1.3 Overrides of older investigation files

When implementing from `01`–`06g`, apply these corrections:

- Ignore every mention of `site_id`, `sites`, `site_user`, `site_languages`, and the `author` role.
- Ignore 3-letter (`eng`, `fra`) URL prefixes and `lang_ISO_639_3` columns; use 2-letter `locale`.
- Ignore `field_values` (EAV) in `04` §8.2. In `05` §5.2 ignore `content_translations.keywords_legacy`, `content_revisions`, and `contents.status/published_at/expires_at` (replaced by decisions 10, 11, 15).
- Ignore all "Data migration" sections.
- `05` §5.1 "decide whether status is per translation" is resolved: per translation.
- `05` §1.5 / §3.2 date URL segment and `date` parse rule are dropped.

---

## 2. Database Schema & Eloquent Models (summary)

Full DDL, casts and relationships are in `specs/01-database-schema.md`. Architectural rules imposed here:

1. **Engine/charset:** InnoDB, `utf8mb4`, real foreign keys, `NULL` instead of legacy sentinels (`0`, `''`).
2. **Phase 1 tables:** `site_settings`, `languages`, `users` (+ `role`), `content_types`, `media_types`, `contents`, `content_translations`, `content_redirects`, `tags`, `content_tag`, `media`, `media_translations`, `content_media`, `option_lists`, `option_list_items`, `fields`, `field_assignments`.
3. **Content model:**
   - `contents` = language-neutral structure + language-neutral custom field values (`fields` JSON).
   - `content_translations` = per locale: `title`, `subtitle`, `slug`, `path`, `status`, `published_at`, `expires_at`, translatable custom field values (`fields` JSON), `content_blocks` JSON.
   - `tags` + `content_tag` pivot attach to `contents`; `tags.name` is translatable.
4. **Custom field values** are JSON objects keyed by field `handle` on `contents`, `content_translations`, `media`, `media_translations`, `users`, `site_settings`. A field with `translatable = true` is stored on the translation row, `false` on the parent row. Definitions: `fields`, `field_assignments`, `option_lists`, `option_list_items`.
5. **Polymorphism:** `field_assignments.owner_type/owner_id` is the only polymorphic relation in Phase 1. `Relation::enforceMorphMap` is mandatory (registered once in `AppServiceProvider::boot()`):

   | Alias | Model |
   |---|---|
   | `content` | `App\Models\Content` |
   | `content_translation` | `App\Models\ContentTranslation` |
   | `content_type` | `App\Models\ContentType` |
   | `media` | `App\Models\Media` |
   | `media_type` | `App\Models\MediaType` |
   | `user` | `App\Models\User` |
   | `site` | `App\Models\SiteSettings` |

6. **Visibility:** `ContentTranslation::scopePublished()` is the only definition of "publicly visible". Every public surface (page, home, menu, breadcrumbs, language switcher, feeds, search, sitemap) must use it.
7. **Locale columns** are `char(2)` with an FK to `languages.code`.

---

## 3. Admin (Filament) & Public (Blade) Flows

### 3.1 Application layout

```
app/
  Actions/               single-purpose action classes (one public handle())
  Enums/                 Role, FieldType, PublishStatus
  Filament/Resources/    ContentResource, MediaResource, TagResource, UserResource,
                         LanguageResource, ContentTypeResource, MediaTypeResource,
                         FieldResource, OptionListResource
  Filament/Pages/        Site settings page
  Http/Controllers/      PublicContentController, SearchController, FeedController
  Http/Requests/         public-facing Form Requests (admin validation lives in Filament forms/Actions)
  Models/
  Policies/              ContentPolicy, MediaPolicy, TagPolicy, UserPolicy
  Services/              SiteSettings accessor, NavTree, PathParser
database/{migrations,factories,seeders}
resources/views/themes/{name}/          layouts, content/{handle}.blade.php, partials
resources/views/components/blocks/      <type>.blade.php per content block type
lang/{locale}/                           cms.php, ui.php
specs/
```

### 3.2 Admin (Filament)

- Panel path `/admin`; login via the Laravel starter kit; only authenticated users with a `Role` may enter.
- Resources: content (per-locale translation editing, Builder for `content_blocks`), media, tags, users, languages, content types, media types, fields, value lists, plus a site settings page.
- Custom field inputs are generated from `field_assignments` for the record's owner (content type / media type / site / user). One shared form-schema builder and one shared save Action serve all scopes.
- Visibility: **Editor** sees Content, Media, Tags and own profile. **Admin** additionally sees Users, Languages, Site settings, Content types, Media types, Fields, Value lists.
- Authorization is enforced server-side (never hide-only):
  - `Gate::define('manage-users' | 'manage-settings' | 'manage-structure', fn (User $u) => $u->role === Role::Admin)`.
  - `ContentPolicy`, `MediaPolicy`, `TagPolicy` allow both roles; Filament resources delegate `canViewAny()` etc. to these gates/policies.
- Guard rails: cannot demote or delete the last Admin; users cannot change their own role.

### 3.3 Public (Blade)

- Theme resolved from `site_settings.theme` via `View::addNamespace('theme', resource_path("views/themes/{$theme}"))`; assets via Vite (Tailwind). Alpine.js for interactivity (menus, language switcher, galleries). No jQuery.
- Routes (catch-all last):

  ```php
  Route::get('/search', SearchController::class)->name('search');
  Route::get('/feed/{format}/{locale?}/{content?}', FeedController::class)->whereIn('format', ['rss', 'atom'])->name('feed');
  Route::get('/{locale}/{path?}', PublicContentController::class)
      ->where('locale', '<non-default active locale codes>')->where('path', '.*');
  Route::get('/{path?}', PublicContentController::class)->where('path', '.*');
  ```

- URL rules:
  - Default locale has **no prefix**; every other active locale uses `/{2-letter}/`. The rule is global, never conditional on translation count.
  - A page URL is its materialised `content_translations.path` (e.g. `development/file-structure`), unique per locale. Only `/p{n}` (pagination, last segment only) and `/view/{media}` (media viewer) are recognised suffixes. **No date segment** and no `YYYY[-MM[-DD]]` rule.
  - Reserved first segments: `admin`, `search`, `feed`, `media`, `tag`, `storage`, `build`, `up`, and every active locale code. Forbidden slugs: `^p\d+$`, `view`, any locale code.
- Lookups use `ContentTranslation::published()` for the request locale; miss → `content_redirects` (301) → 404. A valid locale without that translation is a 404 and never loops.
- Rendering: one typed view model per page; Blade `{{ }}` escaping everywhere; only sanitised richtext and rendered blocks printed raw.
- Component pages: after structured fields, `content_blocks` are iterated in order and rendered with `<x-dynamic-component :component="'blocks.'.$block['type']" :data="$block['data']" />`; unknown block types are skipped and logged.

---

## 4. Business Rules, Actions & Seeders

### 4.1 Cross-cutting rules

1. **Publishing (per translation):** public when `status = published` AND (`published_at` null or `<= now()`) AND (`expires_at` null or `> now()`) — see `ContentTranslation::scopePublished()` in spec 01. `contents` rows have no status.
2. **Slugs/paths:** `Str::slug($title, '-', $locale)`; sibling collision appends `-2`; `path` = ancestor slugs + own slug in the same locale. Renaming or re-parenting rewrites paths of the item and descendants in one transaction and writes `content_redirects`. A parent lacking a translation in the locale yields a validation error, never a loop.
3. **Locales:** only active `languages` rows are usable; the default language and languages with translations cannot be deactivated; fallback chain: requested → default locale.
4. **Custom fields:** validated server-side from `fields.rules` + `field_assignments.required` (never from request-supplied rules); multi-select stored as JSON array; richtext purified on save; `fields.handle` unique, `^[a-z][a-z0-9_]*$`, not a reserved view key.
5. **Tags:** unique `slug`, translatable `name`; `/tag/{slug}` and search use the pivot and published translations only.
6. **Deletion:** content soft-deleted in a transaction; blocked (or children re-parented) when children exist.
7. **Security:** CSRF on all state changes, bound parameters only, no state-changing GET, authorisation on every admin and media endpoint.
8. **Media:** validated MIME/extension/size; Intervention derivatives cached on disk; path traversal blocked.

### 4.2 Action classes

`app/Actions/<Domain>/<Verb><Noun>.php`, constructor-injected dependencies, one public `handle()`, wrapped in `DB::transaction` when multi-table. Phase 1 actions are named in spec 01 §4.2.

### 4.3 Seeders

Idempotent (`updateOrCreate` on natural keys). `DatabaseSeeder` order: `LanguageSeeder`, `SiteSettingsSeeder`, `ContentTypeSeeder`, `MediaTypeSeeder`, `FieldSeeder`, `AdminUserSeeder`, then `DemoContentSeeder` only when `app()->isLocal() || app()->runningUnitTests()`. Definitions are in spec 01 §4.4.

### 4.4 Quality gates

- Pint (`vendor/bin/pint --format agent`) and Larastan pass in CI; Pest runs on SQLite and MySQL 8.
- Packages (per `07` §2): `filament/filament`, `symfony/intl`, `spatie/laravel-translatable`, `intervention/image-laravel`, `stevebauman/purify`, `spatie/laravel-feed`, starter-kit auth. Any other dependency needs approval.

---

## 5. Acceptance Criteria (Pest feature tests)

1. **Bootstrap** — Given a fresh checkout, When `php artisan migrate:fresh --seed` runs on SQLite and MySQL, Then it succeeds, one `site_settings` row exists, default language `en` exists, four content types and five media types exist, and an admin exists when `ADMIN_*` env values are set.
2. **Roles** — Given an Editor, When they request admin Users, Languages or Site settings, Then 403; Given an Admin, Then 200; Given an Editor, When they open Content and Media, Then 200.
3. **Last admin guard** — Given exactly one Admin, When deleting or demoting them, Then it is rejected and the role is unchanged.
4. **Locale URLs** — Given default `en` and active `fr`, When requesting `/about` and `/fr/about`, Then each resolves its own translation; `/en/about` does not resolve as a locale prefix (404 unless a path `en/about` exists).
5. **Per-translation publishing** — Given a content with a published `en` and a draft `fr` translation, When requesting `/page` and `/fr/page`, Then 200 and 404; Given `published_at` in the future or `expires_at` in the past, Then 404.
6. **No date segment** — Given a blog and an entry, When the entry URL is generated, Then it equals `blog-slug/entry-slug`; When requesting `/blog/2010-05-02/entry-slug`, Then 404.
7. **Custom field storage** — Given translatable `body` and language-neutral `copyright` assigned to a content type, When content is saved, Then `content_translations.fields.body` and `contents.fields.copyright` hold the values and no `field_values` table exists.
8. **Content blocks** — Given a translation with `content_blocks` containing a `hero` block and an unknown block, When the page renders, Then the `hero` component output is present, the unknown block is skipped, and the response is 200.
9. **Tags** — Given a tag attached to two contents (one with only a draft translation), When requesting `/tag/{slug}`, Then only the published one is listed.
10. **Morph map** — Given a `FieldAssignment` owned by a `ContentType`, Then `owner_type` is `content_type`; Given an unmapped model as owner, Then `ClassMorphViolationException` is thrown.
11. **Sanitisation** — Given richtext containing `<script>`, When saved, Then the stored value has no script element.
12. **No legacy ETL** — Given the repository, Then no command, migration or seeder references legacy tables (`phsite_`, `c_titles`, `c_metadata`, `s_users`).
