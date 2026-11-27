# Spec 04 – Content Management & Public Routing (Phase 4)

Depends on: `specs/00-architecture-and-stack.md`, `01-database-schema.md`, `02-auth-users-settings.md`, `03-custom-fields-and-blocks.md`.
Sources (read-only): `07-stack-and-decisions.md` (wins on conflict), `05-content-and-routing.md` §1–§5, `01-sitemap.md` (Content menu), `00-MASTER-PLAN.md` Phases 4 and 6, `.clinerules`.
**Out of scope:** legacy ETL / legacy URL redirects, `content_revisions`, date URL segments and filters, media library UI/upload (Phase 5), feeds and search (Phase 7; only their route words are reserved here), a second theme, security headers (Phase 9).

Implementation note: Filament is not yet installed. As in spec 03, class names follow `Filament\Forms\Components\*`; confirm the installed major with `composer show filament/filament` and `search-docs` (Filament 4 moves layout components to `Filament\Schemas\Components`). **Behaviour, not namespaces, is normative.**

---

## 1. Scope & Resolved Decisions

### 1.1 Scope

Phase 4 delivers: (a) admin screens for content types, tags and content (tree/list, per-locale editing, custom fields, blocks, publishing, reorder, delete, draft preview); (b) path materialisation, descendant rebuilds and 301 redirects; (c) the public resolver (`PublicContentController`, `PathParser`), pagination and media-view suffixes, home/auto-home and clean 404s; (d) the cached `NavTree`, typed view models and the `default` Blade theme with Tailwind + Alpine.js.

### 1.2 Reconciliation of `05-content-and-routing.md` with `07` and specs 00–03

| # | `05` says | Decision here | Source |
|---|---|---|---|
| 1 | `site_id` / `Site::current()` | Dropped. One row via `SiteSettings::get()`. | 07 §1, §4 |
| 2 | 3-letter prefixes; prefix only when 2+ translations exist | 2-letter ISO 639-1. Default locale **unprefixed**; every other active locale is always `/{xx}/…`, never depending on translation count. `/en/...` (the default code) is **not** a locale prefix and 404s. | 07 §1, spec 00 #5 |
| 3 | `contents.status/published_at/expires_at` | **Per translation** on `content_translations`; `contents` has none. `ContentTranslation::published()` is the only visibility definition. | spec 00 #11, spec 01 §2.5 |
| 4 | Blog date URL segment, `date` parse rule, `/2010-05` filters | **Dropped.** Entry URL = `blog-slug/entry-slug`; `/blog/2010-05-02/entry-slug` → 404; date-like slugs (`2010`) are legal. | spec 00 #12 |
| 5 | Stored `path` + `content_redirects` | Adopted: materialised, locale-relative `path` (no leading slash), unique per locale; renames/moves rewrite descendants in one transaction and write 301 rows. | spec 01 #08–#09 |
| 6 | `keywords_legacy`, CSV keywords | Dropped. `tags` + `content_tag` pivot; `/tag/{slug}` (listing page itself is Phase 7). | spec 00 #10 |
| 7 | `content_revisions` | Not in Phase 4. | spec 00 #15 |
| 8 | `field_values` EAV | Dropped. Hybrid model: structured fields (`CustomFieldSchemaBuilder`, JSON `fields`) **plus** component blocks (`ContentBlocksBuilder`) only when `content_types.has_blocks = true`. | 07 §5, spec 03 |
| 9 | Two routes `/{locale}/{path?}` + `/{path?}` with a DB-derived locale regex | **One** catch-all `/{path?}`; `PathParser` extracts the locale at request time. A DB-derived route regex is frozen by `route:cache` and goes stale when languages change. *Amends spec 00 §3.3.* | spec 00 §3.3 |
| 10 | Unpublished/missing home still renders | Home = `site_settings.home_content_id` **only if** its translation for the requested locale passes `published()` and the content is not trashed; else **auto-home**. | spec 01 §4.3, spec 02 §4.3 |
| 11 | Home stays in the menu | Home content is removed from menus; its own path **301s to `/`** (`/fr` for `fr`). | `05` §5.4, §5.7 #7 |
| 12 | `/p2` beyond last page → 200 empty | **404.** `/p1` 301s to the unsuffixed URL. `/p{n}` on a non-paginating content → 404. | `05` §5.7 #5 |
| 13 | Parser accepts any parent chain | Exact `(locale, path)` lookup; wrong chain → 404 (or 301 via a redirect row). | `05` §5.3 |
| 14 | `/fra` hangs (parent title row missing) | An active locale with no matching translation is a clean 404. Path building never loops: a parent without a translation in that locale is a **validation error** at save; ancestor traversal uses a visited set and a depth cap. | `05` §3.6, spec 01 §4.3 |
| 15 | Blog prev/next by menu order | By `published_at` then `id` among **published siblings**. | `05` §5.4 |
| 16 | No preview; unpublished page 404 even for admins | Per-translation status plus an authenticated **draft preview** (§3.4), never via a public URL parameter. | `05` §5.3 |
| 17 | Slug regenerated on every save | Slug generated **once** (create / new translation); afterwards changes only when the editor edits the slug field. Title edits never move URLs. | `05` §1.5 |
| 18 | Slugs not unique; empty slug for non-Latin titles | `Str::slug($title, '-', $locale)`; sibling collision → `-2`, `-3`; empty slug → validation error. | spec 00 §4.1 |
| 19 | Inverted flags `index_home`, `index_rss` | Positive flags `show_on_home`, `in_feed`, `children_in_menu`, `has_blocks`, `is_index`, `parent_type_id`. | spec 01 #03 |

### 1.3 Further resolved decisions

| # | Topic | Decision |
|---|---|---|
| 1 | Visibility is **not inherited** for direct URLs | A published translation stays reachable when an ancestor is draft (spec 00 §2.6). Compensation: **menus hide unpublished subtrees**, breadcrumbs skip unpublished ancestors, and the editor warns when a parent has no published translation in that locale. |
| 2 | Parent rules | Shared `ContentParentRules` (§4.2): a type with `parent_type_id` requires a parent of exactly that type; a type without one may be a root or sit under any **non-index** content; an `is_index` type has no `parent_type_id`; max depth `cms.content.max_depth` (8). |
| 3 | Seeder change | `blog_entry.parent_type_id` = the `blog` type (spec 01 §4.4 left it null). |
| 4 | Reserved slugs | `config('cms.reserved_slugs')`: `admin, search, feed, media, tag, storage, build, up, livewire, login`, checked for **root-level** slugs; `^p[0-9]+$`, `view` and every language code (active or not) are forbidden **at any depth**. |
| 5 | Media view URL | `{path}/view/{media_id}` (numeric id). Resolves only for media attached through `content_media`, `media.is_published = true`, not trashed; otherwise 404. |
| 6 | Paginating contents | Only `is_index` types (blog: `posts_per_page`; gallery: `thumbs_per_page`) and the auto-home (`posts_per_page`). |
| 7 | Auto-home | Default locale: always 200. Other locale: 200 only when at least one published item exists, else 404. |
| 8 | Draft preview | Route `GET /admin/preview/{content}/{locale}` (`content.preview`): panel access + `update` policy; renders any status with a banner, `noindex`, `Cache-Control: no-store, private`. |
| 9 | Policies | `ContentPolicy`/`TagPolicy`: Admin and Editor; `forceDelete` and content-type screens require `manage-structure`. |
| 10 | Delete | Blocked while children exist (`ContentHasChildrenException`). Soft delete keeps path reservation (spec 01 §4.3). |
| 11 | View data | Blade views receive **one** variable `$vm` (`PageViewModel`); strings escaped with `{{ }}`; richtext fields wrapped as `HtmlString` when the view model is built. |
| 12 | Theme fallback | Namespace `theme` resolves `[themes/{active}, themes/default]` so a partial theme overrides only what it needs. |
| 13 | Frontend packages | Tailwind + Alpine.js are settled (`.clinerules`). If `alpinejs` is missing from `package.json`, adding it needs user approval at implementation time. |

### 1.4 Amendments to earlier specs (apply when implementing)

- Spec 00 §3.3: replace the two locale/non-locale routes by the single catch-all in §3.3.
- Spec 01 §4.4 `ContentTypeSeeder`: `blog_entry.parent_type_id` → `blog`. Spec 02 `Languages\SaveLanguage`: refuse a code equal to an existing root slug.
- Spec 01 §2.5 `ContentTranslation`: add `publicationState(?CarbonInterface $at = null): PublicationState` (`Draft|Scheduled|Live|Expired`), derived from the same columns and tested for agreement with `scopePublished()`.

---

## 2. Database Schema & Eloquent Models

### 2.1 Migrations

**No new tables or columns.** Phase 4 uses `content_types`, `contents`, `content_translations`, `content_redirects`, `tags`, `content_tag`, `content_media`, `site_settings` exactly as in spec 01 §2.3. The seeder change in §1.4 is data only.

### 2.2 Enums, config, exceptions

```php
enum PublicationState: string { case Draft = 'draft'; case Scheduled = 'scheduled'; case Live = 'live'; case Expired = 'expired'; }
```

`config/cms.php` additions:

```php
'reserved_slugs' => ['admin', 'search', 'feed', 'media', 'tag', 'storage', 'build', 'up', 'livewire', 'login'],
'content' => ['max_depth' => 8, 'recent_limit' => 5, 'nav_depth' => 2],
'nav_cache_ttl' => 3600,
```

Exceptions in `App\Exceptions` (extend `DomainException`, shown as Filament notifications): `ParentCycleException`, `InvalidParentTypeException`, `MissingParentTranslationException`, `ReservedSlugException`, `ContentHasChildrenException`, `ContentTypeRuleException`.

### 2.3 Model additions (on top of spec 01 §2.5 / spec 03 §2.3)

| Model | Additions |
|---|---|
| `Content` | `scopeRoots()`; `ancestors(): Collection` (walks `parent_id` with a visited set and `max_depth` cap, never loops); `isDescendantOf(Content $other): bool`; `descendantIds(): array` (breadth-first, capped); `translationFor(string $locale): ?ContentTranslation` (uses the loaded relation). `booted()`: `saved`/`deleted`/`restored` call `NavTree::flush()`. |
| `ContentTranslation` | `publicationState()`; `url(): string`; `scopeInLocale(string)`; `scopeWithLiveContent()` = `whereHas('content')` (non-trashed). Public queries always chain `published()->withLiveContent()`. `booted()`: flush nav cache on `saved`/`deleted`. |
| `ContentType` | `allowedParentQuery(): Builder<Content>` implementing §4.2 rules. |
| `ContentRedirect` | `target(): ?ContentTranslation` (published translation of `content_id` in `locale`). |

`App\Support\ContentUrl` is the **only** URL builder: `path(string $locale, string $path): string` returns `/{path}` for the default locale and `/{locale}/{path}` otherwise; `forTranslation(ContentTranslation)` returns `/` (or `/xx`) for the home content; `Content::urlFor($locale)` delegates to it.

### 2.4 Factories and indexes

`ContentFactory` states `ofType(string $handle)`, `childOf(Content)`, `withTranslation(string $locale, array $attrs)`; `ContentTranslationFactory` keeps `published()/draft()/scheduled()/expired()` and derives `slug`/`path` from `title` and the parent's path; `TagFactory`. Existing indexes suffice: `(locale, path)` unique drives public lookup, `(parent_id, position)` drives menus and reorder, `(locale, status, published_at)` drives listings.

---


## 3. Admin (Filament) & Public (Blade) Flows

### 3.1 `ContentTypeResource` (Admin only, group "Structure")

`canAccess()` = `Gate::allows('manage-structure')`; routes 403 for Editors; hidden from navigation. Pages list/create/edit; no bulk delete.

- **Table:** `label`, `handle`, `template`, icons for `is_index`, `has_blocks`, `children_in_menu`, `show_on_home`, `in_feed`; parent type label; `contents_count`; assignments count.
- **Form:**

| Input | Component | Rules / behaviour |
|---|---|---|
| `handle` | `TextInput` | create: `required\|max:50\|regex:/^[a-z][a-z0-9_]*$/\|unique:content_types,handle`; edit: disabled, not dehydrated |
| `label` | locale `Tabs` | default-locale input required, max 255 |
| `template` | `TextInput` | `required\|regex:/^content\.[a-z][a-z0-9_]*$/`; the view must exist (`view()->exists('theme::'.$template)`) |
| `is_index` | `Toggle` | when on, `parent_type_id` is hidden and nulled |
| `parent_type_id` | `Select` of other types | visible only when `is_index` is off; optional; never itself |
| `show_on_home`, `in_feed`, `children_in_menu`, `has_blocks` | `Toggle` | positive logic |

**`is_index` vs `parent_type_id` rules** (enforced in `SaveContentType`, not only the form):

1. `is_index = true` forces `parent_type_id = NULL` (an index type is a listing root).
2. `parent_type_id`, when set, references another existing type; cycles (`A → B → A`) are rejected with `ContentTypeRuleException`.
3. A type that is the `parent_type_id` of another type should normally be `is_index`; this is helper text only, not an error.
4. Changing `is_index` or `parent_type_id` while contents of the type exist is allowed only if every existing content still satisfies `ContentParentRules`; otherwise `ContentTypeRuleException` lists the first 10 offending ids and nothing is saved. Turning `is_index` off while the type has children is therefore rejected.
5. Deleting a type with contents is blocked (`restrictOnDelete`); `DeleteContentType` checks first. Changing `has_blocks` never deletes stored blocks (spec 03 §4.1).

**`FieldAssignmentsRelationManager`** (spec 03 §3.3, `$relationship = 'fieldAssignments'`, owner `content_type`) is attached in `getRelations()` and shown on the edit page only. Assigned fields drive the `ContentResource` form for that type.

### 3.2 `TagResource` (Admin and Editor, group "Content")

Pages list/create/edit. **Table:** `name` (admin locale, fallback default), `slug`, `contents_count`; searchable on slug. **Form:** `slug` (`required|alpha_dash|lowercase|unique:tags,slug`, immutable after create because it is public), `name` locale tabs (default locale required, max 100). Deletion goes through `Tags\DeleteTag` (detach then delete in a transaction; the confirmation shows the number of affected contents). Tag slugs live under `/tag/`, so reserved-slug checks do not apply.


### 3.3 `ContentResource` (Admin and Editor, group "Content")

Model `Content`, `ContentPolicy`. Pages `ListContents`, `CreateContent`, `EditContent`.

**List, two modes** (toggle remembered in the session):

- **Tree mode (default):** roots first, children indented (lazy per parent); columns: `title` (admin locale, fallback default, then `#id`), type badge, one status badge per active locale (`Draft`, `Scheduled`, `Live`, `Expired`, or `—` when untranslated, from `publicationState()`), `show_in_nav` toggle, `updated_at`. **Sibling reordering:** `->reorderable('position')`, active only while a single parent level is shown; a drop calls `ReorderContents`.
- **List mode:** flat; search on title/slug/path (joined translations); filters: type, status (any locale), locale, parent, `TrashedFilter`.
- **Row actions:** Edit, Preview (per locale), Delete, Restore, Force delete (force requires `manage-structure`). **Bulk:** show/hide in navigation; publish/unpublish for a chosen locale (calls `SaveContentTranslation` per row; failures reported); delete (blocked rows reported, never silently skipped).

**`Content\ReorderContents::handle(?int $parentId, array $orderedIds)`:** ignores ids whose `parent_id` differs, renumbers **all** siblings `1..n` in one transaction (ties by `id`), flushes the nav cache. New content is appended at `max(position)+1` among its siblings.

**Form (create and edit).** *Structure section (language-neutral):*

| Input | Behaviour |
|---|---|
| `content_type_id` | `Select`, required on create. On edit disabled when the content has children or is the home page; otherwise changeable only if the new type satisfies `ContentParentRules` |
| `parent_id` | Searchable `Select` fed by `ContentType::allowedParentQuery()`, excluding the content **and all its descendants**; label = default-locale title + path; empty = root. Server-side `ContentParentRules` (§4.2) re-check cycle, type, depth and translation presence |
| `user_id` | `Select` of users; defaults to the current user |
| `show_in_nav` | `Toggle`, default on |
| `tags` | `Select::multiple()` with `createOptionForm`; saved by `Tags\SyncContentTags` |
| `fields` | `CustomFieldSchemaBuilder::neutral('content_type', $typeId, 'fields')` |

*Per-locale tabs:* one tab per **active** language (`Language::active()` by `position`, native name from `symfony/intl`), bound to `translations.{locale}.*`:

| Input | Rules |
|---|---|
| "Translate into {language}" toggle (non-default locales) | Off = no row. Turning it off for an existing row asks for confirmation and deletes only that translation; the **default-locale translation is mandatory** for new content |
| `title` | `required\|max:255` |
| `subtitle` | `nullable\|max:255` |
| `slug` | prefilled from title on create / new translation only; editable; `required\|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/\|max:255`; reserved, `p\d+`, `view` and language codes rejected; shows the resulting **path preview** |
| `meta_description` | `nullable\|max:320` |
| `status` | `Select` of `PublishStatus` (default `draft`), **independent per locale** |
| `published_at` / `expires_at` | `DateTimePicker` in the user's timezone, stored UTC; `expires_at` `after:published_at` when both set |
| structured fields | `CustomFieldSchemaBuilder::translatable('content_type', $typeId, $locale, "translations.$locale.fields")` |
| `content_blocks` | `ContentBlocksBuilder::make("translations.$locale.content_blocks")` **only when the type's `has_blocks` is true** (spec 03 §4.1) |

Each tab header shows the `publicationState()` badge; a warning appears when the parent has no **published** translation in that locale.

**Page behaviour:**

- `CreateContent::handleRecordCreation()` and `EditContent::handleRecordUpdate()` call `Content\SaveContent` (§4.1), which runs everything in **one transaction**; any `ValidationException`/`DomainException` aborts all writes.
- Edit header actions: **Preview** (per locale, new tab), **View live** (only when that translation passes `published()`), **Delete**.
- Changing `parent_id` or a `slug` shows a confirmation "N pages' URLs will change; 301 redirects will be created" using `RebuildContentPaths::preview()`.

### 3.4 Draft preview

`GET /admin/preview/{content}/{locale}` (`content.preview`), middleware `web`, `auth`; `canAccessPanel()` and `ContentPolicy::update` required. Trashed content or a missing translation → 404. It renders through the same `PageViewModelFactory` and views as public pages with `PageViewModel::$preview = true`: banner "Preview — {state}", `<meta name="robots" content="noindex,nofollow">`, headers `Cache-Control: no-store, private`, and navigation built with the normal published-only rules. No query-string token and no public draft URL exist.

---


### 3.5 Public route registration

`routes/web.php`, **order matters** (the catch-all is last, so specific routes win):

```php
Route::get('/admin/preview/{content}/{locale}', ContentPreviewController::class)->middleware(['web', 'auth'])->name('content.preview');
Route::get('/search', SearchController::class)->name('search');                          // Phase 7
Route::get('/feed/{format}/{locale?}/{content?}', FeedController::class)
    ->whereIn('format', ['rss', 'atom'])->name('feed');                                  // Phase 7
Route::get('/tag/{tag:slug}', TagController::class)->name('tag');                         // Phase 7 listing
Route::get('/{path?}', PublicContentController::class)->where('path', '.*')->name('content.show');
```

`/admin/*` (Filament), `/livewire/*`, `/storage`, `/build` and `up` are registered earlier by the framework or panel. The catch-all also 404s any path whose first segment is in `cms.reserved_slugs`, so it can never shadow them. Only `GET`/`HEAD` are routed. One catch-all with no database-derived constraint is compatible with `route:cache`.

### 3.6 `PathParser`

`App\Services\PathParser::parse(string $rawPath): ParsedPath` is pure (the only read is the cached `Language::activeCodes()` / `Language::defaultCode()`).

```php
final readonly class ParsedPath
{
    public function __construct(
        public string $locale,
        public bool $localeWasPrefixed,
        public string $path,             // locale-relative, no leading/trailing slash, '' = home
        public int $page,                // 1 when no suffix
        public bool $pageSuffixPresent,  // true for /p1 as well (drives the 301)
        public ?int $mediaId,
        public bool $invalid,            // malformed => 404
        public bool $needsNormalising,   // '//' or trailing slash => 301 to clean URL
    ) {}
}
```

Algorithm on the `/`-split segments:

1. A segment that is `.` or `..`, contains `\`, NUL, uppercase letters or characters outside `[a-z0-9._~%-]` (after one URL-decode), or a total path longer than 700 characters ⇒ `invalid`. Empty segments (`//`) or a trailing slash ⇒ `needsNormalising`.
2. **Locale:** if the first segment is an **active** language code other than the default ⇒ `locale` = it, `localeWasPrefixed = true`, segment consumed. If it equals the **default** code it is **not** a prefix; it stays a slug (a forbidden one, so it 404s). Otherwise `locale` = default.
3. **Media suffix:** the segment `view` must be followed by exactly one positive-integer segment that is the **last**; both are consumed into `mediaId`. Any other use of `view` ⇒ `invalid`.
4. **Page suffix:** if the last remaining segment matches `^p[1-9][0-9]*$` ⇒ `page = n`, `pageSuffixPresent = true`, consumed. Combined with a media suffix ⇒ `invalid`.
5. A first remaining segment in `cms.reserved_slugs` ⇒ `invalid`. The rest joined by `/` is `path`.

There is no date parsing. Slugs are forbidden from matching `^p[0-9]+$`, equalling `view`, or equalling any language code, so suffix and locale parsing never conflict with real pages.


### 3.7 `PublicContentController::__invoke(Request $request, ?string $path = null)`

1. `PathParser::parse($path ?? '')`; `invalid` ⇒ 404 (theme `error_404`, HTTP 404). `needsNormalising` ⇒ 301 to the clean URL, query string preserved.
2. `app()->setLocale($locale)`; the locale comes **only** from the URL (no cookie, session or `Accept-Language`).
3. **Home** (`path === ''`): `HomeResolver::resolve($locale)` returns the home translation iff `home_content_id` is set ∧ the content is not trashed ∧ its translation in `$locale` passes `published()`. Otherwise **auto-home** (§3.8). A non-default locale whose auto-home has no published items ⇒ 404.
4. **Canonical path resolution:**

```php
ContentTranslation::query()->published()->withLiveContent()
    ->where('locale', $locale)->where('path', $path)
    ->with(['content.type', 'content.tags', 'content.author'])->first();
```

5. **Miss ⇒ `ContentRedirect`:** find `(locale, from_path)`; if a row exists **and** its content currently has a published translation in that locale ⇒ 301 to `ContentUrl::forTranslation($target)` (page/media suffixes preserved). Rows reference the **content**, never another path, so redirect chains cannot exist. A redirect to unpublished/trashed content ⇒ 404 (drafts never leak). No row ⇒ 404.
6. **Hit on the home content's own path** (`path !== ''`) ⇒ 301 to `/` (or `/xx`).
7. **Suffixes:** `mediaId` ⇒ §3.9. `/p1` ⇒ 301 to the unsuffixed URL. A page suffix on a type with `is_index = false` ⇒ 404; a page number above the last page ⇒ 404.
8. Build `PageViewModel` via `PageViewModelFactory`; render `theme::` + `content_types.template` (fallback `theme::content.default`).

**Clean 404s (legacy hang fix):** every step is a single indexed lookup; there is no loop. `/fr/about` where `about` has no published `fr` translation ⇒ plain 404 (never a fallback render, never a redirect to `en`); `/fr` when nothing is published in `fr` ⇒ 404; `/xx/about` where `xx` is not an active language ⇒ path `xx/about` ⇒ 404 unless such a path exists. Ancestor traversals (`ancestors()`, `NavTree`, breadcrumbs) use a visited set and `cms.content.max_depth`.

### 3.8 Auto-home, index pagination and language switcher

- **Auto-home:** published translations (`published()->withLiveContent()`) of contents whose type has `show_on_home = true`, ordered by `published_at desc` (null → `created_at`), then `id desc`, `paginate(posts_per_page)`. The page number comes from `ParsedPath::$page` through a custom page resolver; links are `…/p{n}` (`LengthAwarePaginator::withPath()`), rendered **previous/next only** by `theme::partials.pagination`.
- **Blog (`is_index`):** direct published children, same order, `posts_per_page`. **Gallery:** attached published media by `content_media.position`, `thumbs_per_page`.
- **Language switcher / `hreflang`:** for the current content only the locales where it passes `published()`, each URL via `ContentUrl`. The home page alternates are the locale roots.

### 3.9 Media view (`/{path}/view/{id}`)

Loaded through `$content->media()` (the pivot), so non-attached ids 404; requires `is_published` and not trashed. Renders `theme::content.media` with previous/next across the content's ordered media (an id outside the list ⇒ 404). Phase 4 uses the minimal `Media::publicUrl()` (spec 03 §4.5); resizing arrives in Phase 5.

---


### 3.10 `NavTree` service (`App\Services\NavTree`)

```php
public function top(string $locale): array;                            // list<NavItem>, roots
public function forContent(Content $content, string $locale): NavMenu; // sibling menu (title + items)
public function flush(): void;
```

- **One query per locale** loads all non-trashed contents that have a `published()` translation in the locale (`contents` ⨝ `content_translations`: id, parent_id, type id, position, show_in_nav, title, path, type `children_in_menu`). The tree is built in PHP grouped by `parent_id`, ordered `position, title`, and cached under `nav.{version}.{locale}` for `cms.nav_cache_ttl`. `flush()` bumps the `nav.version` key (works on drivers without tags); `Content`/`ContentTranslation` model events and `ReorderContents` call it.
- **Inclusion rules:** an item appears only when `show_in_nav = true` and its translation is published in that locale. **Unpublished subtrees are hidden:** a node that is not published or not in nav is dropped together with all its descendants, even published ones. The home content is removed from both menus (the theme adds a "Home" link).
- **`top($locale)`:** root items; children nested to `cms.content.nav_depth` (2) only for parents whose type has `children_in_menu = true`.
- **`forContent($content, $locale)` (sibling menu):** siblings of `$content` (same `parent_id`); `title` = the parent's title, or the site title for roots; the current item is flagged `current` and kept; children nest only when the item's type has `children_in_menu` and level < `nav_depth`.
- **Depth rules:** level 1 always; level 2 only for `children_in_menu` types; level 3+ never rendered (still reachable by URL).
- Items are immutable `NavItem(title, url, current, active, children)`; `active` marks ancestors of the current page.
- `BreadcrumbBuilder`: ancestors from `Content::ancestors()` (visited-set capped), each linked only if published in the locale, then the current page unlinked.

### 3.11 View models

`App\ViewModels\PageViewModel` (readonly; built by `PageViewModelFactory::forTranslation(ContentTranslation, ParsedPath, bool $preview)`) is the **only** variable passed to theme views (replaces the ~40 legacy variables):

| Property | Content |
|---|---|
| `site` | `SiteViewModel`: `title`, `subtitle`, `locale`, `defaultLocale`, `description`, `copyright`, `feeds` (nullable until Phase 7), `homeUrl` |
| `page` | `PageData`: `id`, `type` (handle), `title`, `subtitle`, `url`, `canonical`, `metaDescription`, `publishedAt`, `updatedAt`, `authorName` (never the e-mail), `tags` (`[label, url]`), `fields` (from `customFields($locale)`; richtext as `HtmlString`), `translation`, `attachments` |
| `breadcrumbs` | `list<array{title, url?}>` |
| `menu`, `topMenu` | `NavMenu`, `list<NavItem>` |
| `children` | `?LengthAwarePaginator` of `PageCard` (`title`, `url`, `excerpt`, `publishedAt`, `authorName`, `fields`) |
| `recent` | `list<PageCard>` (`cms.content.recent_limit`) for blog pages and entries |
| `siblings` | `{previous, next}` for blog entries (by `published_at`, then `id`, among published siblings) |
| `alternates` | `list<array{locale, name, url}>` |
| `seo` | `title`, `description`, `canonical`, `robots`, `og` |
| `media` | `?MediaViewData` on `/view/{id}` |
| `preview` | `bool` plus state label |

`PageResource` (`JsonResource`) exposes the same shape for later API/feed use. The factory eager-loads (`content.type`, `translations`, `tags`, `author`, `media`) so queries per page are bounded and asserted in tests.


### 3.12 Theme structure (`resources/views/themes/default`)

```
layouts/app.blade.php        head (seo, hreflang, canonical), masthead, main (@yield), footer
content/{static_page,blog,blog_entry,gallery,home,media,default}.blade.php
error_404.blade.php
partials/{masthead,footer,breadcrumbs,nav-tree,language-switcher,pagination,seo,page-card,attachments,draft-banner}.blade.php
```

`ThemeServiceProvider` registers `View::addNamespace('theme', [resource_path("views/themes/{$active}"), resource_path('views/themes/default')])` with `$active` = `SiteSettings::get()->theme` (a missing folder falls back to `default`). Views `@extends('theme::layouts.app')` and `@include('theme::partials.x')`. Assets via Vite: `resources/css/app.css` (Tailwind) and `resources/js/app.js` (Alpine.js). No jQuery.

### 3.13 Per-type views

| View | Content |
|---|---|
| `static_page` | title, subtitle, `fields.body` raw (`HtmlString`), `<x-content-blocks :translation="$vm->page->translation" />`, attachments; sidebar sibling menu |
| `blog` | title, description, paginated `children` as `page-card` (excerpt field, else truncated text), prev/next pagination, recent + sibling sidebar |
| `blog_entry` | previous / index (parent) / next, title, byline (author name + date via Carbon `translatedFormat` in the site timezone), body, tags, blocks, recent sidebar |
| `gallery` | title, description, thumbnail grid of attached media linking to `…/view/{id}`, prev/next pagination |
| `home` | auto-home: paginated `children` cards. A designated home renders through **its own type's view** |
| `media` | viewer: image / `<video>` / `<audio>` by `mime_type`, prev/next across the content's media, link back |
| `default` | fallback for a type whose template is missing: title, body, blocks |
| `error_404` | 404 body inside the site chrome with home link and language switcher; no content titles |

All values print with `{{ }}`; `{!! !!}` is used only for `HtmlString` richtext fields and inside the `ContentBlocks` component. `<x-content-blocks />` (spec 03 §4.5) is placed **after** the structured fields in `static_page`, `blog`, `blog_entry` and `default`; it renders only when the type's `has_blocks` is true and skips (and logs) unknown block types.

### 3.14 Tailwind + Alpine.js interactions

| Interaction | Implementation |
|---|---|
| Mobile menu | `x-data="{ open: false }"` on the masthead; toggle button with `aria-expanded`, `@keydown.escape.window`, `@click.outside` |
| Language switcher | Alpine dropdown (`x-show`, `x-transition`, `x-cloak`) over `alternates`; the list is plain `<ul>` markup so links work without JS |
| Nav tree | nested `<ul>`; children of `active` ancestors expanded by default; `x-data="{ expanded: @js($item->active) }"` |
| Gallery / media viewer | `@keydown.left.window` / `@keydown.right.window` navigate to server-rendered prev/next URLs |
| Draft banner | static, not dismissible |

No user-controlled data is interpolated into Alpine expressions (only `@js()` or `data-*`). Tailwind utilities only; `[x-cloak]{display:none}` lives in `app.css`.

---


## 4. Business Rules, Actions & Seeders

### 4.1 Actions (`app/Actions/<Domain>/<Verb><Noun>.php`, one public `handle()`, `Gate::authorize` for the actor)

| Action | Behaviour |
|---|---|
| `Content\SaveContent` | `handle(User $actor, ?Content $content, array $data): Content`. One `DB::transaction`: validate the parent with `ContentParentValidator`; create/update `contents` (new content gets `position = max+1` among siblings); per locale call `SaveContentTranslation`; `SaveCustomFieldValues` (spec 03 §3.7, neutral + per-locale); `SaveContentBlocks` (spec 03 §4.4, skipped when `has_blocks` is false); `SyncContentTags`; `RebuildContentPaths` when the parent or any slug changed; nav cache flushed once after commit. The default-locale translation is required on create. |
| `Content\SaveContentTranslation` | `handle(Content $content, string $locale, array $data): ContentTranslation`. Validates (§4.3); generates the slug only on create; resolves sibling collisions (`-2`, `-3`, …) against `(locale, path)` inside the transaction; computes `path` = parent's path + slug (the parent **must** have a translation in that locale, else `MissingParentTranslationException`); writes a `content_redirects` row for the old path when the path changes. |
| `Content\RebuildContentPaths` | `handle(Content $content, ?string $locale = null): int` and `preview(...)` (count only, no writes). Recomputes `path` for the content and all descendants (breadth-first, parents first, visited set, depth cap) in **one transaction**. For each changed path: `upsert` `content_redirects(locale, old path → content_id)`; delete redirect rows whose `from_path` now equals a live path. A descendant lacking a translation in that locale is skipped; a descendant whose ancestor lacks it aborts the whole rebuild with `MissingParentTranslationException`. Returns the number of rewritten paths. |
| `Content\ReorderContents` | §3.3. |
| `Content\DeleteContent` | `ContentHasChildrenException` when any non-trashed child exists; otherwise soft delete and nav flush. The home setting is kept (the public resolver treats a trashed home as absent). `RestoreContent` refuses when the parent is trashed. `forceDelete` needs `manage-structure`, is blocked while any child row (even trashed) exists, frees the paths and nulls `home_content_id` through the FK. |
| `Content\ToggleTranslationStatus` | `handle(ContentTranslation $t, PublishStatus $status, ?CarbonInterface $publishedAt = null)`; used by bulk publish/unpublish. |
| `Content\DeleteContentTranslation` | Removes one locale's row; refused for the default locale and when any descendant has a translation in that locale (it would lose its ancestor path). |
| `Tags\SyncContentTags`, `Tags\DeleteTag` | spec 01 §4.2 / §3.2. |
| `ContentTypes\SaveContentType`, `DeleteContentType` | §3.1 rules; `Gate::authorize('manage-structure')`. |

### 4.2 `ContentParentRules` (`App\Rules\ContentParentRules` + `ContentParentValidator::assert(?Content $content, ContentType $type, ?Content $parent)`)

The Rule drives the form; the validator re-runs inside `SaveContent` against the database, never against submitted state.

1. `parent` null is allowed for every type **except** one with `parent_type_id` (a `blog_entry` cannot be a root).
2. Type with `parent_type_id` ⇒ `parent.content_type_id` must equal it, else `InvalidParentTypeException`.
3. Type without `parent_type_id` ⇒ the parent's type must **not** be `is_index` (a page cannot sit under a blog or gallery).
4. **Cycle:** the parent must not be the content itself nor any of its descendants ⇒ `ParentCycleException`.
5. **Depth:** the resulting depth, including the content's own subtree, ≤ `cms.content.max_depth`.
6. The parent must not be trashed.
7. For every locale being saved the parent needs a translation in that locale (`MissingParentTranslationException`). A **published** child under an unpublished parent is allowed, with a UI warning.

### 4.3 Slug, path and publishing validation (`SaveContentTranslation`)

| Column | Rule |
|---|---|
| `title` | `required\|string\|max:255` |
| `slug` | `required\|max:255\|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/`; not `^p[0-9]+$`, not `view`, not any language code (active or not); at **root level** not in `cms.reserved_slugs` (`ReservedSlugException`). Generated slugs get a `-2`, `-3` suffix on a sibling collision; a slug typed by the editor that collides fails validation. The `(locale, path)` unique index is the final arbiter: SQLSTATE 23000 is mapped to a validation error (generated slugs retry once with the next suffix) |
| generated slug | `Str::slug($title, '-', $locale)`; an empty result ⇒ validation error "enter a slug" |
| `path` | system-generated; ≤ 700 characters (validation error otherwise); unique per locale |
| `status` | `Rule::enum(PublishStatus::class)` |
| `published_at`, `expires_at` | `nullable\|date`; `expires_at` `after:published_at` when both are set; stored in UTC |
| `meta_description` | `nullable\|string\|max:320` |


### 4.4 Edge cases

- **Title vs slug:** editing only the title never changes slug or path. Editing a slug rewrites the item and **all descendants** in that locale in one transaction and writes redirects; other locales are untouched.
- **Parent move:** paths are recomputed in **every locale** of the content; if any locale's new parent lacks a translation the whole move is refused naming the locale.
- **Redirect integrity:** renaming back to an old path deletes that redirect row; a redirect never shadows a live path (live lookup runs first); repeated moves keep one row per old path.
- **Soft-deleted content** keeps its `(locale, path)` reserved; creating a page with the same path shows a validation message pointing at the trashed item.
- **Unpublish / expire / schedule:** the page 404s immediately (no response caching); its redirects remain but resolve only while the target is published.
- **Home content:** if its translation is unpublished the site falls back to auto-home; its own path 301s to `/`; changing its type or deleting it asks for confirmation.
- **Deactivated languages:** spec 02 forbids deactivating a language that has translations, so no translation is orphaned.
- **`has_blocks` off:** stored blocks are retained but neither shown nor saved (spec 03 §4.1). Orphan field values stay inert.

### 4.5 Authorization

`ContentPolicy`: `viewAny/view/create/update/delete/restore/reorder` ⇒ Admin and Editor; `forceDelete` ⇒ `manage-structure`. `TagPolicy`: Admin and Editor. `ContentTypeResource` and its relation manager ⇒ `manage-structure`, re-checked in the Actions. Public routes need no authentication; the preview route requires panel access and `ContentPolicy::update`.

### 4.6 Seeders (idempotent, no legacy data)

- `ContentTypeSeeder` (amended): `blog_entry.parent_type_id` = `blog`.
- `DemoContentSeeder` (local/testing only; uses the Actions so paths and redirects are real): a home page (`home_content_id` set), a nested page (`development` → `file-structure`), a blog with entries (one live, one scheduled, one expired, one with a draft `fr` translation), a gallery with attached media, tags, one page with `content_blocks` (hero, rich_text, call_to_action); `fr` translations for the home page and one other page only.

---


## 5. Acceptance Criteria (Pest feature tests)

Files: `tests/Unit/PathParserTest.php`, `tests/Feature/Admin/{ContentTypeResource,TagResource,ContentResource,ContentPreview}Test.php`, `tests/Feature/Content/{SaveContent,PathMaterialisation,Redirects,ParentRules,Publishing,Reorder,Delete}Test.php`, `tests/Feature/Public/{Routing,Pagination,HomePage,NotFound,Media}Test.php`, `tests/Feature/Navigation/NavTreeTest.php`, `tests/Feature/Theme/{Rendering,Escaping}Test.php`. Filament pages via `Livewire::test()`; models via factories (`UserFactory::admin()/editor()`); time controlled with `$this->travelTo()`.

### 5.1 `PathParser` (dataset-driven unit tests)
1. **Locale** — Given default `en` and active `fr`, When parsing `fr/about`, Then locale `fr`, path `about`, prefixed; `about` ⇒ `en`, not prefixed; `en/about` ⇒ locale `en`, path `en/about` (not a prefix, later 404); inactive `de/about` ⇒ path `de/about`.
2. **Page suffix** — `blog/p2` ⇒ path `blog`, page 2; `blog/p1` ⇒ `pageSuffixPresent` true; `p2` alone ⇒ page 2, path `''`; `p2/blog` ⇒ path `p2/blog`, page 1; `blog/p0` and `blog/p` ⇒ plain slugs.
3. **Media suffix** — `gallery/view/12` ⇒ mediaId 12; `gallery/view`, `gallery/view/x`, `gallery/view/1/2`, `view/3/gallery` and `gallery/p2/view/3` ⇒ invalid.
4. **No date rule** — `blog/2010-05-02/entry` ⇒ path unchanged.
5. **Malformed** — `a/../b`, uppercase, backslash, NUL, 701 characters and a first segment in `reserved_slugs` ⇒ invalid; `a//b` and a trailing slash ⇒ `needsNormalising`.

### 5.2 Content CRUD & admin access
6. **Create** — Given an Admin or Editor and the default language, When creating a `static_page` titled "About us", Then `contents` and an `en` translation exist with slug `about-us`, path `about-us`, status `draft`, `position` = max+1, author = actor.
7. **Access** — Given an Editor, Then Content and Tag resources return 200; the ContentType resource and its relation manager return 403 and are absent from navigation; invoking `SaveContentType` directly raises `AuthorizationException`; force delete of content is denied.
8. **Per-locale tabs** — Given active `en` and `fr`, When the form renders, Then there is one tab per active language, `fr` may stay untranslated, and creating content without an `en` translation fails validation.
9. **Structured fields and blocks** — Given a type with `body` assigned and `has_blocks = true`, When saving, Then neutral values land in `contents.fields`, translatable ones in `content_translations.fields` and blocks in `content_blocks` via `SaveContentBlocks`; with `has_blocks = false` the Builder is absent and a posted `content_blocks` is ignored.
10. **Atomic save** — Given an invalid custom-field value in the `fr` tab, When saving, Then a validation error is shown and nothing (content, `en` translation, tags) is written.
11. **Tags** — Given an existing tag plus a newly created one, When saving, Then the pivot holds exactly those tags; `TagResource` rejects duplicate or non-`alpha_dash` slugs and does not allow changing a slug after creation; deleting a tag detaches it.
12. **Delete** — Given content with children, When deleted, Then `ContentHasChildrenException` and no change; a leaf is soft-deleted, disappears from the public site and navigation, and can be restored only while its parent is not trashed; force delete is blocked with children and needs `manage-structure`.

### 5.3 Content types
13. **`is_index` vs `parent_type_id`** — When saving a type with `is_index = true` and a `parent_type_id`, Then the stored `parent_type_id` is `NULL`; a type cannot be its own parent; a cycle `A → B → A` fails; turning `is_index` off for a type that has children fails listing offending ids with nothing changed; deleting a type with contents fails.
14. **Handle & template** — `handle` is immutable after create; a `template` whose view does not exist fails validation; the `FieldAssignmentsRelationManager` appears on the edit page only.


### 5.4 Per-translation publishing
15. **Independence** — Given a content with `en` published and `fr` draft, When requesting `/page` and `/fr/page`, Then 200 and 404; publishing `fr` afterwards makes `/fr/page` 200 without touching `en`.
16. **Dates** — Given `published_at` in the future ⇒ 404 until time passes it (inclusive); `expires_at` in the past ⇒ 404 (exclusive at the boundary); `draft` with valid dates ⇒ 404. The admin badges show `Scheduled`, `Expired`, `Live`, `Draft` and agree with `scopePublished()` for every case in spec 01 §5 #9.
17. **Bulk** — Given three contents, When bulk publishing locale `fr`, Then only rows with an `fr` translation change and untranslated rows are reported.

### 5.5 Slugs, paths and descendant rebuilds
18. **Slug generation** — Given titles "Crème brûlée" and "日本語" in `en`, Then the first yields `creme-brulee` and the second a non-empty transliteration or a validation error when empty; a sibling with the same title gets `-2`, then `-3`; the same slug under different parents is allowed.
19. **Forbidden slugs** — Given `p2`, `view`, `fr`, `en`, `admin`, `search`, `feed`, `media`, `tag`, `Admin`, `a b`, When saved, Then each fails; `admin` is allowed at depth ≥ 2 (`docs/admin`), while `p2`, `view` and language codes are forbidden at any depth.
20. **Path materialisation** — Given `development` → `file-structure`, Then paths are `development` and `development/file-structure`; `(locale, path)` is unique per locale and the same path may exist in two locales.
21. **Title edits keep URLs** — When only the title changes, Then slug, path and redirects are unchanged.
22. **Descendant rebuild** — Given a three-level tree, When the root slug changes from `development` to `docs`, Then all three paths are rewritten in one transaction; a forced exception part-way leaves every path and redirect row unchanged.
23. **Move** — When a page moves to another parent, Then its and its descendants' paths change in all its locales; if the new parent has no `fr` translation while the page has one, the move is refused naming `fr` and nothing changes; no infinite loop occurs.
24. **Locale independence** — A slug change in `fr` does not alter `en` paths.

### 5.6 301 redirects
25. **Rename** — Given a published page renamed from `old` to `new`, When requesting `/old`, Then 301 to `/new`; `/fr/old` is unaffected unless `fr` was renamed; query string and `/p2` or `/view/{id}` suffixes are preserved.
26. **Descendants** — Given a rebuilt tree, When requesting each old descendant path, Then each 301s to its new path in a single hop; repeated moves keep one redirect row per old path.
27. **Safety** — Given a redirect whose target is now draft, trashed or expired, When requested, Then 404 (no leak); renaming back deletes the redirect row; a live path wins over a redirect row with the same `from_path`.

### 5.7 Parent cycle & type validation
28. **Cycle** — Given A → B → C, When setting A's parent to C or to A, Then `ParentCycleException`; the form's parent select excludes the content and all descendants; a forged Livewire payload is rejected server-side.
29. **Type constraint** — Given `blog_entry` (`parent_type_id` = blog), When the parent is a static page or null, Then `InvalidParentTypeException`; under a blog it succeeds; a `static_page` under a blog or gallery fails; a `static_page` under another page succeeds.
30. **Depth & trashed parent** — Given `max_depth` 3, When a fourth level is saved or the parent is trashed, Then it is rejected.
31. **Missing parent translation** — Given a parent without an `fr` translation, When saving a child's `fr` translation, Then `MissingParentTranslationException` and no row is created.

### 5.8 Reordering
32. **Reorder** — Given siblings at positions 3, 1, 1, 0, When reordered by an id list, Then positions are exactly `1..n` in that order, ids of other parents are ignored, the nav cache is flushed and menus show the new order.


### 5.9 Public routing & pagination
33. **Locales** — Given default `en` and active `fr`, When requesting `/about`, `/fr/about` and `/en/about`, Then the first two resolve their own translation and `/en/about` is 404; `/fr` renders the `fr` home, or 404 when `fr` has nothing published.
34. **Canonical path** — Given `development/file-structure`, Then `/development/file-structure` ⇒ 200; `/features/file-structure` ⇒ 404; `/file-structure` ⇒ 404.
35. **Untranslated locale** — Given a page with only an `en` translation, When requesting `/fr/page`, Then a clean 404 (no hang, no redirect, no fallback render); likewise `/fr/unknown` and an inactive `/xx/page`.
36. **Reserved routes** — `/search`, `/feed/rss`, `/tag/x` and `/admin` still reach their own handlers; a root page with slug `search` cannot be saved.
37. **No date segment** — Given blog `news` and entry `hello`, Then the entry URL is `news/hello`; `/news/2010-05-02/hello` and `/news/2010/hello` are 404; a root page slug `2010` is reachable.
38. **Pagination** — Given a blog with 25 published entries and `posts_per_page` 10, Then `/news` lists 1–10, `/news/p2` 11–20, `/news/p3` 21–25 with prev/next links only; `/news/p4` ⇒ 404; `/news/p1` ⇒ 301 to `/news`; `/about/p2` on a non-index page ⇒ 404; draft, scheduled, expired and untranslated entries are excluded from lists and counts.
39. **Media view** — Given media attached to a gallery, Then `/gallery/view/{id}` ⇒ 200 with prev/next; unattached, unpublished, trashed or unknown ids, and `view` without an id ⇒ 404.
40. **Normalisation and methods** — `/about/` and `//about` ⇒ 301 to `/about` (query string preserved); `POST /about` ⇒ 405.

### 5.10 Home page
41. **Designated home** — Given `home_content_id` pointing at a live page, Then `/` renders it with its own type's view, it is absent from the menu, and its own path 301s to `/`.
42. **Fallback** — Given the home content is soft-deleted, draft in the locale, scheduled or expired, or `home_content_id` is unset, Then `/` renders the auto-home listing published `show_on_home` items, paginated at `/p2`.
43. **Locales** — Given `fr` with no published content, Then `/fr` ⇒ 404; with a published `fr` home ⇒ 200.

### 5.11 Navigation trees
44. **Sibling menu** — Given a page with siblings, Then `forContent()` returns siblings ordered by `position` then title, titled with the parent's title (site title for roots), flagging the current item.
45. **Top menu** — Given roots and children, Then `top()` returns published roots with `show_in_nav = true`; children appear only under types with `children_in_menu = true` and only to depth 2.
46. **Hidden subtrees** — Given an unpublished (draft, scheduled, expired or `show_in_nav = false`) parent with a published child, Then neither appears in menus, while the child's direct URL still resolves; breadcrumbs skip the unpublished ancestor.
47. **Locale isolation & cache** — Given `en` and `fr` menus, Then each lists only its own published items; a second call issues zero queries; saving or reordering content or changing a translation's status flushes the cache and the next call reflects it.
48. **Query budget** — Given a page with 20 children, Then rendering issues no more than a fixed number of queries (no N+1), asserted with the query log.

### 5.12 Draft preview
49. **Access** — Given a draft translation, When a guest requests the public URL, Then 404; the preview URL redirects a guest to login; an Admin or Editor gets 200 with the banner, `noindex` and `Cache-Control: no-store, private`; a user without panel access gets 403; trashed content or a missing translation ⇒ 404; no query-string token grants access.
50. **Scope** — Given the preview of a draft, Then other pages' drafts are not listed in menus.


### 5.13 Blade rendering
51. **Per-type views** — Given one published content of each type, Then `static_page`, `blog`, `blog_entry`, `gallery` and the auto-home render with 200, the expected headings, a canonical link and `hreflang` alternates only for locales published for that content; the language switcher lists only those locales.
52. **Hybrid page** — Given a `static_page` with structured fields and blocks, Then fields render first and then `<x-content-blocks>` output in order; with `has_blocks = false` no block output appears.
53. **Typed view model** — Given any public page, Then the view receives `$vm` (a `PageViewModel`) and no legacy loose variables (`assertViewHas('vm')` plus a view-data key whitelist).
54. **Escaping** — Given a title `"><script>alert(1)</script>`, a subtitle with quotes and a `text` field containing HTML, Then the response contains escaped output only and `<meta>`/`<title>` stay well-formed; sanitised richtext renders raw while an unsanitised plain-field value does not; the author e-mail never appears.
55. **404 page** — Given a missing path, Then HTTP 404 with the `error_404` view inside the site chrome, containing no content titles or draft data.
56. **Theme fallback** — Given the active theme lacks `content/gallery`, Then the `default` theme's view renders; an unknown theme name falls back to `default`.
57. **Alpine hooks** — Given a rendered page, Then the masthead contains `x-data`, `aria-expanded` and the language switcher as plain links; no inline script or Alpine expression contains user-supplied strings.

### 5.14 Static checks
58. **Single visibility definition** — Public queries in `app/Http`, `app/Services` and `app/ViewModels` use `published()` and `withLiveContent()`; none compares `status` directly (static test).
59. **Route table** — `php artisan route:list` shows the catch-all last, `route:cache` succeeds, and no route uses a database-derived locale pattern.
60. **No legacy** — Nothing in this phase's code references date URL segments, `content_revisions`, `contents.status`, `keywords_legacy`, 3-letter locale codes, `generate_uri` or `site_id`.

