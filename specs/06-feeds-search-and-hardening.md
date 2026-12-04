# Spec 06 – Feeds, Search, Tag Archives, Security Hardening & Final Seeding (Phases 7–10)

Depends on: `specs/00-architecture-and-stack.md`, `01-database-schema.md`, `02-auth-users-settings.md`, `03-custom-fields-and-blocks.md`, `04-content-and-routing.md`, `05-media-engine.md`.
Sources (read-only): `docs/investigation/07-stack-and-decisions.md` (wins on conflict), `00-MASTER-PLAN.md` (Phases 7–10, cross-cutting checklist), `01-sitemap.md` (Observations, public controllers), `05-content-and-routing.md` §3.7–§3.8 (legacy feeds and search), `.clinerules`.
**Out of scope:** legacy ETL or legacy URL redirects, the legacy `feed/{lang}/id/{id}/{date}` date segment, XML sitemap (optional in the master plan, not built here), Scout/Meilisearch, `content_revisions`, a second theme, search over media titles (media have no public listing URL of their own), WAF / reverse-proxy configuration.

Implementation note: Filament classes follow the conventions of specs 03/04 (confirm the installed major with `composer show filament/filament` and `search-docs`). **Behaviour, not namespaces, is normative.** This spec adds **no dependency**; `spatie/laravel-feed` is listed in `07` §2 but is **not used** (decision 1 below).

---

## 1. Scope & Resolved Decisions

### 1.1 Scope

- **Phase 7:** RSS 2.0 and Atom 1.0 feeds (site-wide and per index content), site search, tag archives, feed auto-discovery links.
- **Phase 9:** security headers (including a CSP), rate limiting, an automated audit proving there is no unauthenticated admin surface, static checks for SQL and output escaping.
- **Phase 10:** final `DatabaseSeeder` order, `storage:link`, a full-stack end-to-end verification suite and the release checklist.
- Phase 8 (admin shell) is delivered by specs 02–05; this spec only audits it (§3.3).

### 1.2 Reconciliation of legacy docs and earlier specs

| # | Source says | Decision here | Source |
|---|---|---|---|
| 1 | `07` §2/§6: use `spatie/laravel-feed`, "verify per-locale support" | **Verified as a poor fit; not used.** The package is config/route driven (one registered feed = one fixed URL and item resolver); we need a runtime `{locale}` and `{content}`, a published-only locale-scoped item set and per-format enclosure rules. A small `FeedBuilder` + `FeedRenderer` on `DOMDocument` is simpler than bending it. If the package is already in `composer.json` it stays unused (removal needs approval); it must not be added. | `07` §6, `.clinerules` §2 |
| 2 | `05` §3.7: `feed/{rss\|atom}/{lang}[/id/{id}][/{date}]` | `/feed/{format}/{locale?}/{content?}` (spec 00 §3.3, spec 04 §3.5). `{content}` = numeric content id. Date segment dropped (spec 00 #12). | spec 00/04 |
| 3 | Legacy filter `omit_types_rss` | Positive flag `content_types.in_feed` (spec 01 #03). | spec 01 |
| 4 | Legacy feed included expired content | Feeds use **`ContentTranslation::published()->withLiveContent()`** like every public surface: drafts, scheduled and expired items never appear. | spec 00 §2.6 |
| 5 | Legacy `'http://'.$_SERVER['HTTP_HOST']` for enclosure/image URLs | Absolute URLs from `url()` / `config('app.url')`; scheme forced to `https` in production (§3.2). `HTTP_HOST` is never read. | `05` §3.7 |
| 6 | RSS description fell back `description` → `excerpt` → 100 chars of body | `meta_description` → field `description` → `Str::limit` of the stripped body (`cms.feed.excerpt_length`, 100). | `05` §3.7 |
| 7 | Channel optional `image-poster` field | Dropped (no such field exists). | – |
| 8 | Editor/webmaster published as people | RSS `<author>`/`<managingEditor>`/`<webMaster>` require an e-mail. **E-mail addresses are never published** (spec 04 §3.11). Names go in `<dc:creator>` (RSS) and `<author><name>` (Atom). | spec 04 |
| 9 | Legacy search: no publish/language filter, no pagination, raw SQL, `REGEXP [[:<:]]`, MyISAM FULLTEXT on `c_metadata` | Locale-scoped, `published()->withLiveContent()`, paginated, **bound parameters only**, portable `LIKE … ESCAPE`, optional MySQL FULLTEXT pre-filter. | `05` §3.8, master plan Phase 7 |
| 10 | Legacy `search/k/{keyword}` | `/tag/{tag:slug}` (real `tags` table, spec 00 #10). | spec 00 |
| 11 | Legacy `POST search` | `GET /search?q=` (read-only, linkable, no CSRF token needed). | task |
| 12 | Open item `07` §6: do JSON field values meet search needs? | **Resolved:** a derived plain-text column `content_translations.search_text` (§2.1–2.2). Searching raw JSON would match handles, block type names, `\uXXXX` escapes and markup. | `07` §6 |
| 13 | Spec 04 §1.2 #9: locale only from the URL | Search and tag pages obey it: `/search`, `/tag/{slug}` (default locale), `/{xx}/search`, `/{xx}/tag/{slug}` (other active locales). | spec 04 |

### 1.3 Further resolved decisions

| # | Topic | Decision |
|---|---|---|
| 1 | Feed generation | `DOMDocument`, never string concatenation or Blade, so output is well-formed by construction; characters illegal in XML 1.0 are stripped first. |
| 2 | Feed locale | `{locale}` omitted = default locale. Must match `^[a-z]{2}$` and be an **active** language, else 404. `/feed/rss/{default}` without `{content}` 301s to `/feed/rss`. With `{content}` the locale segment is required (`/feed/rss/en/12`) because optional parameters are positional. |
| 3 | Feed size | Newest `cms.feed.limit` (20), `published_at desc` (null → `created_at`), `id desc`. No pagination. |
| 4 | Per-index feed | `{content}` must be a non-trashed content whose type has `is_index = true` and which passes `published()` in `{locale}`, else 404 (no draft leak). Items = **direct children** passing `published()` in the locale. `in_feed` is **not** applied to an explicitly requested index. |
| 5 | Site-wide feed | Published translations in the locale whose type has `in_feed = true`. A locale with no items returns a valid empty feed (200). |
| 6 | Enclosures | RSS: the **first** published local attachment only (RSS allows one). Atom: **every** attachment as `<link rel="enclosure">`. Attachment = `content_media` by `position`, `media.is_published = true`, not trashed. External media: skipped in RSS (no reliable `length`), included in Atom if `https` (no `length`). |
| 7 | Bodies | `fields.body` + `rich_text` blocks → `RichtextMediaResolver::resolve()` (spec 05 §3.6) → URLs made absolute → `Purify::config('cms_richtext')`. Goes into `<content:encoded>` / Atom `<content type="html">` as escaped text. |
| 8 | HTTP caching | `ETag` + `Last-Modified`, `Cache-Control: public, max-age=300`; matching `If-None-Match` → 304. No server-side cache table. |
| 9 | Search backend | `cms.search.driver` = `like` (default, any database) or `fulltext` (MySQL/MariaDB only). Scout not added (`07` §2). |
| 10 | Search semantics | Whitespace-split terms (max `cms.search.max_terms` = 5); **all terms must match** (AND); one term matches if **any** searched column or tag matches (OR); case-insensitive via column collation. |
| 11 | Tag archive | Tag must exist (route binding) **and** have ≥ 1 published item in the locale, else 404 (names of unpublished-only tags never leak). |
| 12 | Pagination URLs | Tags: `/tag/{slug}/p{n}` (spec 04 §3.7 rules: `/p1` 301s to base, page past the end 404s; `?page=n` 301s to `/p{n}`). Search: `?q=…&page=n` only (`withQueryString()`); `/p{n}` is not valid on `/search`. |
| 13 | Security headers | One `SecurityHeaders` middleware in the `web` group with a **public** and a **panel** CSP profile (§3.2.1). Headers already set by a controller are never overwritten. |
| 14 | Throttling | Named limiters in `AppServiceProvider::boot()`, keyed by `$request->ip()`; behind a proxy `trustProxies` must be configured (§3.2). |
| 15 | Admin credentials | Seeder reads `config('cms.admin.name\|email\|password')` (backed by `.env`); `env()` is never called outside `config/`. |

### 1.4 Amendments to earlier specs (apply when implementing)

- **Spec 01 §2.3 #08 / §2.5:** new migration adds `content_translations.search_text`; `ContentTranslation` gains a `saving` hook (§2.1–2.2).
- **Spec 04 §3.5:** add `/{locale}/search` and `/{locale}/tag/{tag:slug}` routes before the catch-all (§3.2 here). `PathParser` is unchanged (these never reach it).
- **Spec 04 §3.11:** `PageViewModel::$page` becomes nullable and a nullable `listing` (`ListingData`) is added; `SiteViewModel::$feeds` (null until Phase 7) is populated by `FeedLinks` (§3.1.9).
- **Spec 02 §3.1 `Auth\Login`:** adds an IP-only limiter (§3.2.2). **Spec 02 §4.4 `AdminUserSeeder`:** reads `config('cms.admin')`.
- **Spec 00 §4.3:** `DatabaseSeeder` order gains `OptionListSeeder` (already required by spec 03 §4.6).

### 1.5 Security Hardening Checklist (Phase 9)

| # | Item | Implementation | Status |
|---|------|----------------|--------|
| 1 | **CSRF on all state changes** | `@csrf` Blade directive on every form; Laravel's `VerifyCsrfToken` middleware; no state-changing GET endpoints | ✅ Required |
| 2 | **Bound parameters only** | Never concatenate SQL; use Eloquent query builders (`where()`, `whereIn()`, etc.) with parameter binding | ✅ Required |
| 3 | **Output escaping** | `{{ }}` in Blade always escapes; `{{-- --}}` for raw output only from sanitised fields; `e()` helper where needed | ✅ Required |
| 4 | **Authorisation on every admin endpoint** | Filament resources delegate `canViewAny()`/`canCreate()`/`canEdit()` to `ContentPolicy`/`MediaPolicy`/`TagPolicy`; Gates: `manage-users`, `manage-settings`, `manage-structure` = admin only | ✅ Required |
| 5 | **Authorisation on every media endpoint** | `MediaPolicy` checks for `view`, `create`, `update`, `delete` based on role and ownership | ✅ Required |
| 6 | **Upload hardening** | MIME type + extension + size validation; `stevebauman/purify` on save; max 2 files per upload; rate limiting (60/min by IP) | ✅ Required |
| 7 | **Rate limiting** | Named limiters in `AppServiceProvider::boot()`: `login` (10/min), `search` (30/min), `upload` (60/min); `trustProxies` config when behind proxy | ✅ Required |
| 8 | **Secure cookies** | `same_site: 'lax'`, `secure: true` in production (`.env` `SESSION_SECURE_COOKIE=true`, `SESSION_COOKIE_SAME_SITE=lax`) | ✅ Required |
| 9 | **HTTPS enforcement** | `.env` `APP_URL=https://...`; middleware redirects HTTP → HTTPS; HSTS header (`max-age=31536000; includeSubDomains`) | ✅ Required |
| 10 | **Security headers** | `SecurityHeaders` middleware in `web` group with: <br>• **Public CSP**: `default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:` <br>• **Panel CSP**: stricter, `unsafe-eval` disabled | ✅ Required |
| 11 | **HSTS header** | `Strict-Transport-Security: max-age=31536000; includeSubDomains; preload` | ✅ Required |
| 12 | **No unauthenticated admin surface** | Audit test: every admin route returns 302 (unauthenticated) or 200 (authenticated); no route accessible without session | ✅ Required |
| 13 | **Input validation** | Form Requests for all admin actions; Filament form validation from `fields.rules`; never trust request-supplied rules | ✅ Required |
| 14 | **SQL injection prevention** | Eloquent only; no raw `DB::select(DB::raw(...))` in public-facing code; FULLTEXT with bound parameters only | ✅ Required |
| 15 | **XSS prevention** | `stevebauman/purify` on rich text save; Blade `{{ }}` escaping; no `htmlentities` needed when using Purify | ✅ Required |
| 16 | **File path traversal blocking** | All media paths resolved through `Storage::path()` with whitelisted directory; no client-supplied paths in URLs | ✅ Required |
| 17 | **Rate limiting on search** | Prevents abuse; `throttle:search` limiter; 10 requests/min per IP for unauthenticated, 60 for authenticated | ✅ Required |
| 18 | **CSRF exemption policy** | Exempt only: GET routes that return data (never state-changing); all POST/PUT/PATCH/DELETE must have CSRF | ✅ Required |
| 19 | **Password policy** | `Password::min(12)`; no legacy `alpha_dash`/8-char rules; password confirmation required on change | ✅ Required |
| 20 | **Session fixation protection** | `SessionRegenerateMiddleware` with `rotate`; session regenerated on login | ✅ Required |

### 1.6 Feeds Specification Summary (Phase 7)

| # | Item | Implementation |
|---|------|----------------|
| 1 | **Feed formats** | RSS 2.0 and Atom 1.0, per locale |
| 2 | **Feed URLs** | `/feed/{format}/{locale?}/{content?}` <br>• `{locale}` omitted = default locale <br>• Must be active language, else 404 <br>• `{content}` = numeric content ID |
| 3 | **Feed size** | `cms.feed.limit` (20), newest first, `published_at desc` |
| 4 | **Per-index feed** | `{content}` must be non-trashed, type has `is_index = true`, passes `published()` in `{locale}`, else 404 |
| 5 | **Site-wide feed** | Published translations in locale where type has `in_feed = true`; empty locale = valid 200 empty feed |
| 6 | **Enclosures** <br>• RSS: first published local attachment only <br>• Atom: every attachment as `<link rel="enclosure">` <br>• External media: skipped in RSS, included in Atom if `https` |
| 7 | **Bodies** | `RichtextMediaResolver::resolve()` → absolute URLs → `Purify::config('cms_richtext')` <br>→ `<content:encoded>` (RSS) / `<content type="html">` (Atom) |
| 8 | **HTTP caching** | `ETag` + `Last-Modified`; `Cache-Control: public, max-age=300`; `If-None-Match` → 304 |
| 9 | **Feed auto-discovery** | `<link rel="alternate" type="application/rss+xml" title="…" href="/feed/rss">` <br>and `<link rel="alternate" type="application/atom+xml" …>` in head of HTML |
| 10 | **Per-translation filtering** | Feeds use `ContentTranslation::published()->withLiveContent()` like every public surface |
| 11 | **Author emails** | Never published in feeds; names in `<dc:creator>` (RSS) / `<author><name>` (Atom) |
| 12 | **Feed generation** | `DOMDocument`, never string concatenation or Blade; characters illegal in XML 1.0 stripped first |
| 13 | **Search terms** | Whitespace-split (max 5); all terms must match (AND); one term matches any searched column or tag (OR) |
| 14 | **Tag archive** | `/tag/{tag:slug}`; tag must exist and have ≥ 1 published item in locale, else 404 |
| 15 | **Search pagination** | `?q=…&page=n` only (`withQueryString()`); `/p{n}` not valid on `/search` |
| 16 | **Search semantics** | Whitespace-split terms, max `cms.search.max_terms` = 5; all terms match (AND); one term matches any column (OR) |
| 17 | **Search driver** | `cms.search.driver` = `like` (default) or `fulltext` (MySQL/MariaDB only) |

---

## 2. Database Schema & Eloquent Models

### 2.1 Migration `add_search_text_to_content_translations_table`

```php
Schema::table('content_translations', function (Blueprint $table) {
    $table->mediumText('search_text')->nullable()->after('content_blocks');   // derived plain text, never rendered
});

if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
    DB::statement('ALTER TABLE content_translations ADD FULLTEXT content_translations_search_ft (title, subtitle, meta_description, search_text)');
}
```

`down()` drops the FULLTEXT index (when present) and the column. The migration is portable: on SQLite `search_text` is a plain column and only the `like` driver exists. No other table changes: `tags` already has `slug` + translatable `name`, and `content_tag.tag_id` is indexed.

### 2.2 Derived search text

`App\Actions\Search\BuildSearchText::handle(ContentTranslation $t): ?string`:

1. Collect every string (or list of strings) in `$t->fields`, plus string values anywhere in `$t->content_blocks[*]['data']`, skipping keys `image_id`, `media_id`, `url`, `href`, `image_size`, `align`, `style`, `type` (ids and URLs are not prose).
2. For each value: replace `<cms-media …>` with a space, `strip_tags`, `html_entity_decode(ENT_QUOTES | ENT_HTML5, 'UTF-8')`, collapse whitespace.
3. Join with one space, strip control characters, `Str::limit` to `cms.search.text_max` (60 000 chars, mb-safe). Empty → `null`.

`ContentTranslation::booted()` registers a `saving` hook that sets `search_text`, so factories, seeders and the admin all populate it. `php artisan cms:search-reindex` (chunked, idempotent) rebuilds every row; it is the only supported repair after a change to the skipped-key list. `search_text` is not in `$fillable`, is in `$hidden`, and is never printed by a view.

`config/cms.php` additions:

```php
'feed' => ['limit' => 20, 'excerpt_length' => 100, 'cache_seconds' => 300],
'search' => ['driver' => env('CMS_SEARCH_DRIVER', 'like'), 'max_terms' => 5, 'min_length' => 2, 'max_length' => 100, 'text_max' => 60000],
'admin' => ['name' => env('ADMIN_NAME', 'Admin'), 'email' => env('ADMIN_EMAIL'), 'password' => env('ADMIN_PASSWORD')],
'security' => ['hsts' => true, 'csp_report_only' => env('CMS_CSP_REPORT_ONLY', false)],
```

### 2.3 Model additions (on top of spec 01 §2.5 / spec 04 §2.3)

| Model | Addition |
|---|---|
| `ContentTranslation` | `scopeSearch(Builder, SearchQuery)` (§3.1.7); `scopeFeedOrder()` = `orderByRaw('COALESCE(content_translations.published_at, content_translations.created_at) DESC')->orderByDesc('content_translations.id')` (constant SQL, no user input); `scopeInFeed()` = `whereHas('content.type', fn ($q) => $q->where('in_feed', true))`; `scopeTaggedWith(Tag)` = `whereHas('content.tags', fn ($q) => $q->whereKey($tag->getKey()))`. |
| `Content` | `publishedAttachments(): BelongsToMany` = `media()` constrained to `media.is_published = true` (soft-deleted media excluded by default scope), ordered by `content_media.position`. |
| `Tag` | `publishedTranslationsQuery(string $locale): Builder` = `ContentTranslation::query()->published()->withLiveContent()->inLocale($locale)->taggedWith($this)`; `displayName(string $locale): string` = translated name → default-locale name → `slug`. |
| `SiteSettings` | `feedAuthorName(): ?string` (editor's `name`), `feedWebmasterName(): ?string` (webmaster's `name`); `null` for a missing user; **never** the e-mail. |

### 2.4 Value objects (`app/Services/Feeds`, `app/Services/Search`, `app/ViewModels`)

```php
final readonly class FeedDocument
{
    /** @param list<FeedItem> $items */
    public function __construct(
        public string $format,              // 'rss' | 'atom'
        public string $locale,
        public string $title,
        public string $description,
        public string $link,                // human URL: site home or index page
        public string $selfUrl,             // absolute feed URL
        public ?string $copyright,
        public ?string $authorName,         // site editor
        public ?string $webmasterName,
        public CarbonImmutable $updatedAt,
        public array $items,
    ) {}
}

final readonly class FeedItem
{
    /** @param list<string> $categories  @param list<FeedEnclosure> $enclosures */
    public function __construct(
        public string $id,                  // absolute canonical URL (RSS guid isPermaLink=true, Atom id)
        public string $title,
        public string $url,
        public string $summary,             // plain text; escaped by the DOM
        public string $contentHtml,         // absolute-URL, Purify-cleaned HTML
        public CarbonImmutable $publishedAt,
        public CarbonImmutable $updatedAt,
        public ?string $authorName,
        public array $categories,           // tag names in the feed locale
        public array $enclosures,
    ) {}
}

final readonly class FeedEnclosure
{
    public function __construct(public string $url, public ?int $length, public string $type) {}
}

final readonly class SearchQuery
{
    /** @param list<string> $terms */
    public function __construct(public string $raw, public array $terms, public string $locale) {}
}

final readonly class ListingData
{
    public function __construct(
        public string $kind,                // 'search' | 'tag'
        public string $heading,
        public ?string $query,              // search only; escaped by Blade
        public ?Tag $tag,
        public LengthAwarePaginator $results,   // of PageCard
    ) {}
}
```

### 2.5 Indexes and performance

- Feeds use the existing `(locale, status, published_at)` index, are limited to 20 items and eager-load `content.type`, `content.tags`, `content.author`, `content.publishedAttachments` (query count independent of item count; asserted).
- `LIKE '%term%'` cannot use a B-tree index. Acceptable for the expected volume (`07` §2); the set is first reduced by `locale` + `published()` (indexed). The `fulltext` driver is the documented scale-up path before Scout.
- Tag archives use `content_tag(tag_id)` + the `(locale, status, published_at)` index.

---

## 3. Admin (Filament) & Public (Blade) Flows

No new Filament resource is needed. Admin touch points: `ManageSiteSettings` (spec 02 §3.6) already edits `editor_id`, `webmaster_id`, `posts_per_page` and the translatable site title/subtitle used by feeds; `TagResource` (spec 04 §3.2) already manages tags. The Admin shell audit is in §3.3.

### 3.1 Public flows

#### 3.1.1 Routes (`routes/web.php`; extends spec 04 §3.5; **order matters**, catch-all last)

```php
Route::get('/admin/preview/{content}/{locale}', ContentPreviewController::class)->middleware(['web', 'auth'])->name('content.preview');

Route::get('/search', SearchController::class)->middleware('throttle:search')->name('search');
Route::get('/tag/{tag:slug}/{page?}', TagController::class)->where('page', 'p[1-9][0-9]*')->name('tag');
Route::get('/feed/{format}/{locale?}/{content?}', FeedController::class)
    ->whereIn('format', ['rss', 'atom'])->where('locale', '[a-z]{2}')->whereNumber('content')
    ->middleware('throttle:feeds')->name('feed');

// Localised variants: the locale is validated in the controller against Language::activeCodes()
// (never a route regex built from the database; it would be frozen by route:cache).
Route::get('/{locale}/search', SearchController::class)->where('locale', '[a-z]{2}')->middleware('throttle:search')->name('search.localized');
Route::get('/{locale}/tag/{tag:slug}/{page?}', TagController::class)->where('locale', '[a-z]{2}')->where('page', 'p[1-9][0-9]*')->name('tag.localized');

Route::get('/{path?}', PublicContentController::class)->where('path', '.*')->name('content.show');
```

Rules:

- `/{locale}/search` and `/{locale}/tag/…` abort **404** when `{locale}` is not an active, **non-default** language (so `/en/search` 404s, like `/en/about`); any 404 renders the theme `error_404` view.
- A helper `ContentUrl::search(string $locale)` and `ContentUrl::tag(Tag $tag, string $locale, int $page = 1)` build the correct (prefixed or unprefixed) URLs; views never concatenate them. `ContentUrl::feed(string $format, string $locale, ?Content $index = null)` does the same for feeds (default locale without `{content}` → `/feed/rss`; with `{content}` always `/feed/rss/{locale}/{id}`).
- Only `GET`/`HEAD`. Reserved slugs (`search`, `feed`, `tag`) are already blocked as root slugs (spec 04 §1.3 #4).

#### 3.1.2 `FeedController::__invoke(Request $request, string $format, ?string $locale = null, ?int $content = null)`

1. `$locale ??= Language::defaultCode()`; abort 404 unless `Language::activeCodes()` contains it.
2. If `$content === null` and `$locale` is the default code and the **request path** contained the locale segment, 301 to the canonical `/feed/{format}`.
3. `app()->setLocale($locale)`; resolve the optional index: `Content::query()->with('type')->find($content)` (soft-deleted excluded); abort 404 unless `type->is_index` **and** the content has a translation in `$locale` passing `published()`.
4. `$doc = app(FeedBuilder::class)->build($format, $locale, $index)`; `$xml = app(FeedRenderer::class)->render($doc)`.
5. Response headers: `Content-Type: application/rss+xml; charset=UTF-8` or `application/atom+xml; charset=UTF-8`, `ETag` (`sha1` of the XML, weak-free), `Last-Modified` (`$doc->updatedAt`), `Cache-Control: public, max-age=300`, `X-Content-Type-Options: nosniff`. `Response::isNotModified($request)` → 304 with no body.

The controller contains no query logic; `FeedBuilder` does. No authentication, no session start needed (`web` group is kept for the headers middleware; the feed routes use `withoutMiddleware` for cookies/CSRF-irrelevant `StartSession`, so no `Set-Cookie` is emitted).

#### 3.1.3 `FeedBuilder` (`App\Services\Feeds\FeedBuilder`)

```php
public function build(string $format, string $locale, ?Content $index = null): FeedDocument;
```

- **Item query (site-wide):**

```php
ContentTranslation::query()
    ->published()->withLiveContent()
    ->where('locale', $locale)
    ->inFeed()
    ->feedOrder()->limit(config('cms.feed.limit'))
    ->with(['content.type', 'content.tags', 'content.author', 'content.publishedAttachments'])
    ->get();
```

- **Item query (index):** the same, replacing `inFeed()` with `whereHas('content', fn ($q) => $q->where('parent_id', $index->id))`.
- **Channel:** title = site title in the locale (site-wide) or the index translation title; description = site subtitle (site-wide), or the index `meta_description`/`fields.description` (index), falling back to the site subtitle, then the title (RSS requires a non-empty description); `link` = `ContentUrl::home($locale)` or the index URL; copyright = `site_settings.fields.copyright` for the locale (spec 01 §4.4 assigns it to the `site` owner); `authorName` = `SiteSettings::feedAuthorName()` (`editor_id`), `webmasterName` = `feedWebmasterName()`; `updatedAt` = max item `updated_at` (or `now()` when empty).
- **Item fields:** `title` = translation title; `url`/`id` = `ContentUrl::forTranslation($t)` made absolute; `publishedAt` = `published_at ?? created_at`; `updatedAt` = `updated_at`; `authorName` = the site editor name, else the content author's `name` (the legacy used the site editor; per-author attribution is a fallback, never an e-mail); `categories` = tag display names in the locale.
- **Summary:** `meta_description` → custom field `description` → `Str::limit(strip_tags(body), cms.feed.excerpt_length)`. Always plain text.
- **Body (`contentHtml`)**: built by `FeedBodyRenderer::render(ContentTranslation $t): string`:
  1. `$t->content->customFields($locale)` body field (richtext) plus every `rich_text` block of `$t->renderableBlocks()` in order (unknown/unrenderable blocks skipped, as on the web page).
  2. Each HTML fragment through `RichtextMediaResolver::resolve($html, $locale)` so every `<cms-media>` becomes `<img>`/`<figure>`/`<a>` or is dropped (spec 05 §3.6; the resolver loads the page's media with one query). **No `<cms-media>` element may reach a feed.**
  3. `FeedUrlAbsolutizer::apply($html)` (DOMDocument): `href`/`src` values that are root-relative (`/…`) or relative are resolved against `config('app.url')`; `javascript:`/`data:` URIs are removed; protocol-relative URLs become `https:`.
  4. `Purify::config('cms_richtext')->clean($html)`.
  5. Null/empty body → empty string (the item still has its summary).
- **Enclosures (`FeedEnclosureResolver::forContent(Content $c, string $format): list<FeedEnclosure>`):** iterate `publishedAttachments`; for a local media use `Media::originalUrl()` (absolute), `size_bytes` as `length`, `mime_type` as `type`; skip media with a null `mime_type` or `size_bytes` for RSS. For RSS return at most the first usable one. For Atom return all (external `https` media with `length = null`). The enclosure URL is always `originalUrl()`, never a derivative (spec 05 §3.4) and never hand-built (spec 05 test #72).

#### 3.1.4 `FeedRenderer` (`App\Services\Feeds\FeedRenderer::render(FeedDocument): string`)

`DOMDocument('1.0', 'UTF-8')`, `formatOutput = true`, all text via `createTextNode()` after `XmlSanitizer::clean()` (removes `[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]`). External entities are never involved (no loading).

**RSS 2.0** (`<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:content="http://purl.org/rss/1.0/modules/content/">`):

| Element | Source |
|---|---|
| `channel/title`, `link`, `description` | channel (§3.1.3) |
| `channel/language` | `$doc->locale` (BCP 47, 2-letter) |
| `channel/copyright` | only when set |
| `channel/lastBuildDate`, `item/pubDate` | RFC 822 (`->toRfc822String()`, UTC) |
| `channel/dc:creator` | editor name when set (no `managingEditor`/`webMaster`, which need e-mails) |
| `channel/atom:link rel="self" type="application/rss+xml"` | `$doc->selfUrl` |
| `item/title`, `link`, `guid isPermaLink="true"`, `description` (summary), `content:encoded` (body HTML), `dc:creator`, `category*` | item |
| `item/enclosure url length type` | first enclosure only |

**Atom 1.0** (`<feed xmlns="http://www.w3.org/2005/Atom" xml:lang="{locale}">`):

| Element | Source |
|---|---|
| `title type="text"`, `subtitle`, `id` (= `link`), `updated` (RFC 3339), `rights` | channel |
| `link rel="self" type="application/atom+xml"`, `link rel="alternate" type="text/html"` | selfUrl / link |
| `author/name` | editor name, else the site title (Atom requires an author at feed or entry level) |
| `entry/title`, `id`, `link rel="alternate"`, `published`, `updated`, `author/name`, `category term="{tag}"*`, `summary type="text"`, `content type="html"` | item |
| `entry/link rel="enclosure" href type length?` | **all** enclosures |

The renderer is pure (no queries). A document with zero items renders a valid channel/feed.

#### 3.1.5 `SearchRequest` (`App\Http\Requests\SearchRequest`, public; spec 01 §3)

```php
public function authorize(): bool { return true; }
public function rules(): array
{
    return ['q' => ['required', 'string', 'min:2', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000']];
}
```

`prepareForValidation()`: `q` is trimmed, internal whitespace collapsed, control characters removed. On validation failure the controller does **not** redirect or flash (it is a GET): it renders `theme::content.search_results` with HTTP 200 and a message (`lang/{locale}/ui.php` key `search.too_short`), an empty paginator and no query echo beyond the escaped input. Missing `q` shows the empty search form.

#### 3.1.6 `SearchController::__invoke(SearchRequest $request, ?string $locale = null)`

1. Locale resolution as in §3.1.1; `app()->setLocale($locale)`.
2. `SearchQuery::fromRequest()`: split `q` on whitespace, drop empty terms, keep at most `cms.search.max_terms` (extra terms ignored), preserve case. **No** operator characters have meaning (`%`, `_`, `\`, quotes, `+`, `-`, `*` are literals).
3. Query:

```php
$results = ContentTranslation::query()
    ->published()->withLiveContent()
    ->where('locale', $query->locale)
    ->search($query)                                   // §3.1.7
    ->feedOrder()                                      // newest first; ties by id
    ->with(['content.type', 'content.tags'])
    ->paginate(SiteSettings::get()->posts_per_page)
    ->withQueryString();
```

4. Builds `PageCard` rows (title, URL via `ContentUrl`, excerpt around the first match when possible, else the standard excerpt; escaped by Blade, the match is highlighted with a server-built `<mark>` over **escaped** text, never raw input) and a `PageViewModel` with `listing = ListingData('search', …)`, `seo.robots = 'noindex,follow'`, canonical = `/search` (no query). Renders `theme::content.search_results`.
5. Results never include: draft/scheduled/expired translations, soft-deleted contents, other locales, the home page duplicate (home content appears once under its normal path, which 301s to `/`; `ContentUrl` returns `/`).

#### 3.1.7 `ContentTranslation::scopeSearch()` (the only place search SQL is built)

For each term `t` (AND across terms), wrap one `where(function ($q) {…})` containing OR over:

- `content_translations.title`, `subtitle`, `meta_description`, `search_text`, each as `->orWhere($column, 'like', $pattern)` where `$pattern = '%'.escapeLike($t).'%'` and `escapeLike` replaces `\`, `%`, `_` with `\\`, `\%`, `\_`. Because Laravel's grammar binds `$pattern` as a parameter, no user value is ever concatenated into SQL; the explicit `ESCAPE '\'` is added through `whereRaw($column.' LIKE ? ESCAPE \'\\\'', [$pattern])` using only **constant, whitelisted column names** from a class constant array.
- `content.tags`: `orWhereHas('content.tags', fn ($tq) => $tq->where('slug', 'like', $pattern)->orWhere('name->'.$locale, 'like', $pattern))`. The locale key comes from `Language::activeCodes()` (validated 2-letter), never from the request string; on SQLite/MySQL the JSON path is built by the grammar (`whereJsonContains` is not used for substring).
- `fields` and `content_blocks` are **not** queried as JSON; they are covered by `search_text` (§2.2), which includes translatable custom fields and block text. Language-neutral `contents.fields` are included in `search_text` too (`BuildSearchText` also reads `$t->content->fields`).

`cms.search.driver = fulltext` (MySQL/MariaDB only): the scope prepends `whereRaw('MATCH(title, subtitle, meta_description, search_text) AGAINST (? IN BOOLEAN MODE)', [$booleanQuery])` where `$booleanQuery` is built from the terms after **removing** all boolean operators `+ - < > ( ) ~ * " @` (each term becomes `+term*`) and **then** the LIKE conditions still run, so results are a subset of the LIKE semantics and identical on every driver. If the database is not MySQL/MariaDB the driver silently falls back to `like`.

The query builder never receives a request string in an identifier position (column, operator, direction, JSON path).

#### 3.1.8 `TagController::__invoke(Tag $tag, ?string $page = null, ?string $locale = null)`

1. Locale as in §3.1.1. `?page=n` (non-suffix) → 301 to `/tag/{slug}/p{n}` (and `n = 1` to the base).
2. `$page` suffix `p1` → 301 to the base URL. A page past the last page → 404.
3. Query: `$tag->publishedTranslationsQuery($locale)->feedOrder()->with(['content.type', 'content.tags'])->paginate(posts_per_page, page: $n)` with `->withPath(ContentUrl::tag($tag, $locale))` so links are `/tag/{slug}/p{n}` and previous/next-only pagination (`theme::partials.pagination`) is reused.
4. Zero published items in the locale → 404 (decision 11). Otherwise render `theme::content.tag` with `ListingData('tag', $tag->displayName($locale), …)`, `seo.robots = 'index,follow'`, canonical = the tag URL (page 1 canonical for later pages is the page URL itself), and `alternates` = the locales where the tag has ≥ 1 published item.
5. Tag links in `PageData::$tags` and `page-card` use `ContentUrl::tag()`.

#### 3.1.9 Feed auto-discovery (`theme::partials.seo`)

`FeedLinks::forPage(PageViewModel-building context)` returns `list<array{title, type, href}>` and is exposed as `$vm->site->feeds`. `theme::partials.seo` (included in `<head>` of `layouts/app.blade.php`) prints, **in addition** to canonical/hreflang/robots/OG tags from spec 04:

```blade
@foreach ($vm->site->feeds as $feed)
    <link rel="alternate" type="{{ $feed['type'] }}" title="{{ $feed['title'] }}" href="{{ $feed['href'] }}">
@endforeach
```

Rules: the current locale's site RSS and Atom feeds appear on **every** public page (`application/rss+xml`, `application/atom+xml`; titles `"{site title} – RSS"` / `"… – Atom"`, localised); pages whose content `type->is_index` additionally list that index's RSS and Atom feeds; search and tag pages list only the site feeds; the 404 and draft-preview pages list none (preview also has `noindex`). Feed alternates are emitted only for locales that exist (the current locale only; other locales are discoverable from their own pages). The partial prints values only through `{{ }}`. `theme::partials.footer` shows visible RSS/Atom links built from the same `FeedLinks` data.

---

### 3.2 Security hardening (Phase 9)

#### 3.2.1 `App\Http\Middleware\SecurityHeaders`

Appended to the `web` group in `bootstrap/app.php` (`$middleware->web(append: [SecurityHeaders::class])`) so it covers the public site, Filament, Livewire and feeds. It runs **after** the response is built and only sets a header when the response does not already carry it (`$response->headers->has()`), so `MediaDerivativeController` (spec 05 §3.4) keeps its own `X-Content-Type-Options`.

| Header | Value | Notes |
|---|---|---|
| `X-Frame-Options` | `SAMEORIGIN` | Also mirrored by CSP `frame-ancestors 'self'`. |
| `X-Content-Type-Options` | `nosniff` | |
| `Referrer-Policy` | `strict-origin-when-cross-origin` | |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=(), payment=(), usb=()` | |
| `Cross-Origin-Opener-Policy` | `same-origin` | |
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains` | Only when `cms.security.hsts` is true **and** `$request->isSecure()`; never on plain HTTP/local. `preload` is not sent (owner decision). |
| `Content-Security-Policy` (or `-Report-Only` when `cms.security.csp_report_only`) | profile below | Not sent on feed XML, 304 or redirect responses. |

`SecurityHeaders` also removes `X-Powered-By` (`header_remove`) and never adds `Server`/version headers.

**CSP profiles** (built by `App\Services\Security\ContentSecurityPolicy::for(Request): string`; directives joined with `; `):

| Directive | Public profile (everything outside `/admin`, `/livewire`) | Panel profile (`/admin/*`, `/livewire/*`) |
|---|---|---|
| `default-src` | `'self'` | `'self'` |
| `script-src` | `'self' 'unsafe-eval'` (+ Vite dev origin when `app()->isLocal()`) | `'self' 'unsafe-inline' 'unsafe-eval'` (Filament/Livewire inline bootstrap) |
| `style-src` | `'self' 'unsafe-inline'` (Tailwind output is a file; inline styles come from `style="…"` on component blocks and the Alpine `x-cloak` pattern) | same |
| `img-src` | `'self' data: https:` (external https media, spec 05 §4) | `'self' data: blob: https:` |
| `media-src` | `'self' https:` | `'self' blob: https:` |
| `font-src` | `'self' data:` | `'self' data:` |
| `connect-src` | `'self'` (+ `ws://localhost:*` / Vite origin in local) | `'self'` (+ Vite origin in local) |
| `frame-src` | `https://{host}` for every host in `config('cms.embed_hosts')` (spec 03 §1.3; YouTube/Vimeo) | same |
| `object-src` | `'none'` | `'none'` |
| `base-uri` | `'self'` | `'self'` |
| `form-action` | `'self'` | `'self'` |
| `frame-ancestors` | `'self'` | `'self'` |
| `upgrade-insecure-requests` | only when `app()->isProduction()` | same |

Notes and honest limits (to be recorded in the README):

- **`'unsafe-eval'` is required by the standard Alpine.js build** (expressions are compiled with `new Function`); `'unsafe-inline'` is **not** granted for scripts on the public site, so injected inline `<script>` is blocked. Moving to `@alpinejs/csp` (no `'unsafe-eval'`) would forbid the inline expressions used in spec 04 §3.14 and is a possible later change, not part of this phase.
- Inline `<script>` blocks are therefore forbidden in themes; data reaches Alpine only through `@js()`/`data-*` attributes (spec 04 §3.14), and the Vite assets are same-origin files (`/build/*`).
- The panel profile is weaker (`'unsafe-inline'` scripts) because Filament v-requires it; the panel is authenticated and Purify/escaping remain the primary XSS defence. If the installed Filament major supports nonces, switch the panel profile to a per-request nonce (behaviour requirement: no weaker than this table).
- Embeds are limited to the allow-list; the `media_embed` block and `<iframe>` rendering already re-check the host and use `sandbox` (spec 03 §4.5, spec 05 §4).
- `cms.security.csp_report_only = true` lets an operator trial a stricter policy; tests run with enforcement on.

#### 3.2.2 Rate limiting (`AppServiceProvider::boot()`)

```php
RateLimiter::for('search',            fn (Request $r) => Limit::perMinute(30)->by($r->ip()));
RateLimiter::for('feeds',             fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
RateLimiter::for('media-derivatives', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));   // spec 05 §3.4, unchanged
RateLimiter::for('login',             fn (Request $r) => [
    Limit::perMinute(5)->by(Str::lower((string) $r->input('data.email', $r->input('email'))).'|'.$r->ip()),
    Limit::perMinute(20)->by($r->ip()),                                                         // credential stuffing across emails
]);
RateLimiter::for('password-reset',    fn (Request $r) => Limit::perMinute(6)->by($r->ip()));
```

| Surface | Limit | Mechanism |
|---|---|---|
| Admin login (spec 02 §3.1) | 5/min per email+IP **and** 20/min per IP | Filament login page's built-in rate limiter (5/min email+IP, spec 02) plus the IP-only `login` limiter applied by `throttle:login` on the `filament.admin.auth.login` route (`->middleware('throttle:login')` through the panel's `authMiddleware`/route registration or a route-level wrapper; behaviour is normative) |
| Password reset request/consume | 6/min per IP | `throttle:password-reset` |
| `GET /search`, `/{locale}/search` | 30/min per IP | `throttle:search` |
| `GET /feed/*` | 60/min per IP | `throttle:feeds` |
| `GET /media/{media}/{size}/{filename}` (derivatives) | 120/min per IP | `throttle:media-derivatives` |
| Tag archives and pages | none (cacheable, cheap) | – |

Exceeded limits return **429** with `Retry-After`; HTML responses use the theme error view, feeds/derivatives a plain body. Tests use `RateLimiter::clear()` in `beforeEach`.

#### 3.2.3 Transport and cookies

- `config('session.secure')` = `true` when `APP_ENV=production` (via `env('SESSION_SECURE_COOKIE', true)` in `config/session.php`), `http_only` true, `same_site` `lax`. `URL::forceScheme('https')` in `AppServiceProvider::boot()` when `app()->isProduction()` (also fixes absolute feed/enclosure URLs).
- `trustProxies` configured from `TRUSTED_PROXIES` (`config/cms.php` → `bootstrap/app.php`), default none, so `$request->ip()` is correct behind a load balancer and cannot be spoofed via `X-Forwarded-For` otherwise.
- Feed responses emit no cookies (`StartSession` skipped for them, §3.1.2).

#### 3.2.4 Output and input rules re-asserted (each has a static or feature test, §5.3)

1. Public search/tag/feed code builds SQL only through the query builder with bound values; the only raw SQL fragments are constant strings (`orderByRaw` in `scopeFeedOrder`, the optional `MATCH … AGAINST (?)`, `LIKE ? ESCAPE`). No `DB::raw`/`whereRaw` string contains a variable derived from a request.
2. User-supplied text (search query, tag slug, locale) is printed only with `{{ }}` or the feed DOM; `{!! !!}` appears only for `HtmlString` richtext and the blocks component (spec 04 §3.13).
3. No state-changing `GET` route exists (the legacy `cms/media/cache` and `reset_cache` are an Artisan command and a POST action, spec 05).
4. Uploads, derivative paths and the media browser are covered by spec 05 §4 (path traversal guard, MIME validation) and are re-verified in the audit below.

### 3.3 Admin surface audit (Phase 8/9 verification)

The master plan requires "zero unauthenticated admin routes" (`01-sitemap.md` Observations: unauthenticated `cms/install`, `filetree`, `image/*`; state changes via GET).

#### 3.3.1 Route inventory test (`tests/Feature/Security/AdminRouteAuditTest.php`)

Iterates `Route::getRoutes()` and, for every route whose URI starts with `admin` (and the Livewire update/upload endpoints `livewire/*`), requests it as a **guest** (replacing route parameters with `1`), asserting the response is a redirect to `/admin/login`, a 401/403/404 or a 405, **never 200** and never a body containing admin data. The allow-list of guest-accessible admin URIs is exactly:

`admin/login`, `admin/password-reset/request`, `admin/password-reset/reset` (Filament), plus Livewire's own asset/update endpoints (which enforce component authorisation themselves).

A second pass asserts that no route (any prefix) is a legacy path: `cms/*`, `cms/install`, `install`, `filetree`, `image`, `image/*`, `test` all respond **404**. A third pass fails when any `GET`/`HEAD` route's name or URI contains `delete`, `destroy`, `cache`, `clear`, `reset`, `sync` or `scan` and is not on a short reviewed allow-list (`password-reset`), enforcing "no state-changing GET".

#### 3.3.2 Role matrix test

As **Editor**: Users, Languages, Site settings, Content types, Media types, Fields, Value lists → 403; Content, Media, Tags, profile → 200. As **Admin**: all 200. The authorisation must hold for direct URL access and for the Livewire action endpoints (calling a restricted Action through `Livewire::test()` as an Editor throws `AuthorizationException`).

---

## 4. Business Rules, Actions & Seeders

### 4.1 Actions

| Action / service | Responsibility |
|---|---|
| `Search\BuildSearchText` | §2.2 |
| `Feeds\FeedBuilder`, `FeedRenderer`, `FeedBodyRenderer`, `FeedEnclosureResolver`, `FeedUrlAbsolutizer`, `XmlSanitizer`, `FeedLinks` | §3.1 (services, constructor-injected, no static state) |
| `Search\SearchContent::handle(SearchQuery): LengthAwarePaginator` | Wraps the query of §3.1.6 so the controller and tests share one path |
| `Tags\ListTaggedContent::handle(Tag, string $locale, int $page): LengthAwarePaginator` | §3.1.8 |
| `php artisan cms:search-reindex` | Rebuild `search_text` (chunk 200, `--locale=`, idempotent) |
| `php artisan cms:verify-install` | Phase 10 smoke command (§4.5): exits non-zero when the post-seed invariants are broken; usable in CI and deploy scripts |

### 4.2 Validation rule mapping

| Input | Rule |
|---|---|
| `q` | `required\|string\|min:2\|max:100` (after trim/collapse) |
| `page` (query) | `sometimes\|integer\|min:1\|max:1000` |
| feed `{format}` | route `whereIn rss,atom` |
| feed `{locale}` | `^[a-z]{2}$` route constraint + active language check |
| feed `{content}` | numeric route constraint + index/published check |
| tag `{page}` | `^p[1-9][0-9]*$` |

### 4.3 Edge cases

- A query consisting only of `%`, `_` or `\` is searched literally (matches content containing those characters, not everything).
- A search for `' OR 1=1 --` or `"; DROP TABLE contents; --` returns zero rows (or the rows literally containing that text), the tables are intact and the response is 200.
- Case/accent: collation-dependent (`utf8mb4_unicode_ci` ignores both; SQLite `LIKE` is ASCII-case-insensitive only); tests assert ASCII case-insensitivity only.
- Multi-word queries: `"red apple"` matches content that contains both words anywhere (title and body counted together), not the phrase.
- A published item whose only matching text is in a **draft** sibling translation never matches (the query is per translation row).
- A tag with items only in `fr` returns 404 at `/tag/x` and 200 at `/fr/tag/x`.
- An index feed whose children are all draft returns a valid empty feed. A child translated only in `fr` is absent from the `en` index feed.
- Feed item with a trashed attachment or `is_published = false` media: no enclosure; the item still renders.
- Item body with `<cms-media id="999999">` (unresolvable): element removed, feed still valid (`Log::warning` once, spec 05).
- Characters illegal in XML 1.0 (e.g. `\x08`) in a title/body never break the XML (stripped).
- Titles with `&`, `<`, `]]>` are escaped by the DOM; `content:encoded` stores HTML as escaped text, never CDATA (avoids the `]]>` hazard).
- Content with a future `published_at` appears at the instant the time is reached with no cache flush (the feed has no server cache; the HTTP `max-age` is 300 s).
- `If-None-Match` equal to the current ETag → 304.
- `SiteSettings.editor_id` pointing at a deleted user → no author element at the feed level (Atom falls back to the site title).

### 4.4 Authorization

Search, tag and feed endpoints are public and read-only. Preview and admin endpoints keep spec 04 §4.5. The audit in §3.3 is the authorisation regression net.

### 4.5 Seeders & final verification wiring (Phase 10)

`DatabaseSeeder::run()` calls, **in this order**:

| # | Seeder | Runs | Depends on |
|---|---|---|---|
| 1 | `LanguageSeeder` | always | – |
| 2 | `SiteSettingsSeeder` | always | languages (FK `default_locale`) |
| 3 | `ContentTypeSeeder` | always | site settings (sets `default_content_type_id`) |
| 4 | `MediaTypeSeeder` | always | – |
| 5 | `OptionListSeeder` | always | (spec 03 §4.6) |
| 6 | `FieldSeeder` | always | content types, option lists, site settings (assignments to `site`/owner 1) |
| 7 | `AdminUserSeeder` | always | languages (`locale`); skips when an Admin exists; throws in production when `config('cms.admin.password')` is empty |
| 8 | `DemoContentSeeder` | `app()->isLocal() \|\| app()->runningUnitTests()` | all of the above, an admin user (author) |

(Spec 05 requires `site_settings.editor_id`/`webmaster_id` to be settable; the demo seeder sets both to the demo admin so feeds show an author. The production seeder leaves them `NULL`.)

Idempotency: every seeder uses `updateOrCreate`/`firstOrCreate` on its natural key; **running `db:seed` a second time changes no row count, no `id` and does not overwrite edited `site_settings`, `fields.label`, or `image_sizes`**. `DemoContentSeeder` is idempotent on `(locale, path)`. `DemoContentSeeder` additionally guarantees the data the end-to-end suite needs (spec 01 §4.4 list, spec 05 §4.5, plus): a published `en` item in the blog (`in_feed` type) with one attached image (feed enclosure), an item with an `fr` translation, the tag `demo` on two items, and text `Lorem demonstrationem` in a block (search target).

**Storage link:** `php artisan storage:link` is part of the documented setup (`composer run setup`/README, deploy script and CI). `cms:verify-install` fails with a clear message when `public/storage` is missing or does not resolve to `storage/app/public`.

**`php artisan cms:verify-install`** checks, without writing: DB reachable; migrations up to date; exactly one `site_settings` row; default language active; 4 content types, 5 media types; at least one Admin; `storage:link` present; `media` and `media_cache` disks writable; `APP_KEY` set; in production `APP_DEBUG=false`, `APP_URL` is https, `SESSION_SECURE_COOKIE` true. Exit code 1 lists every failure.

**Release checklist (manual, in `README` / `docs`, but only if the owner asks for docs):** `composer install --no-dev`, `cp .env.example .env`, `php artisan key:generate`, `migrate --force --seed` (with `ADMIN_*` set), `storage:link`, `npm ci && npm run build`, `config:cache`, `route:cache`, `view:cache`, `cms:verify-install`, queue worker/cron (media sync, spec 05), HTTPS + trusted proxies.

---

## 5. Acceptance Criteria (Pest feature tests)

Files: `tests/Feature/Feeds/{FeedRoutes,RssFeed,AtomFeed,FeedEnclosures,FeedBodies,FeedLinks}Test.php`, `tests/Feature/Search/{Search,SearchSecurity,SearchReindex}Test.php`, `tests/Feature/Tags/TagArchiveTest.php`, `tests/Feature/Security/{SecurityHeaders,RateLimits,AdminRouteAudit,StaticChecks}Test.php`, `tests/Feature/Setup/{DatabaseSeeder,VerifyInstall,EndToEnd}Test.php`. Models via factories only (`ContentTranslationFactory::published()/draft()/scheduled()/expired()`, `UserFactory::admin()/editor()`, `MediaFactory::image()`); time via `$this->travelTo()`; `Storage::fake('media')`; `RateLimiter::clear()` in `beforeEach`. XML is parsed with `DOMDocument::loadXML()` / `simplexml_load_string()` and queried with `DOMXPath`; HTML with `assertSee`/`assertSeeHtml`/`assertDontSee`. Where a scenario names "locale `fr`", the `fr` language is created active.

### 5.1 Feeds

1. **RSS well-formed** — Given three published blog entries, When `GET /feed/rss`, Then 200, `Content-Type` starts with `application/rss+xml`, the body parses with `DOMDocument::loadXML` without libxml errors, the root is `rss version="2.0"`, `channel` has non-empty `title`, `link`, `description`, `language`=`en`, and exactly three `item`s, each with `title`, `link`, `guid` (`isPermaLink="true"`) and an RFC 822 `pubDate`.
2. **Atom well-formed** — Given the same data, When `GET /feed/atom`, Then 200, `application/atom+xml`, valid XML, root `feed` in the Atom namespace with `xml:lang="en"`, `title`, `id`, `updated` (RFC 3339), `link rel="self"` equal to the request URL, an `author/name`, and three `entry`s each with `title`, `id`, `updated`, `published`, `link rel="alternate"`, `summary`, `content type="html"`.
3. **Self link** — Then the RSS `atom:link rel="self"` and the Atom `link rel="self"` are absolute and equal the requested URL.
4. **Order & limit** — Given 25 published entries, Then the feed has exactly 20 items, newest `published_at` first, ties broken by id descending.
5. **Published filter** — Given one published entry plus a `draft`, a `scheduled` (future `published_at`), an `expired` (past `expires_at`) entry and a published entry whose content is soft-deleted, When `GET /feed/rss` and `/feed/atom`, Then only the published, live entry is present in both. When time travels past the scheduled date, Then the scheduled entry appears; past the expiry, the expired-soon entry disappears.
6. **`in_feed` flag** — Given a published `static_page` (`in_feed = false`) and a published `blog_entry` (`in_feed = true`), Then only the entry is in the site-wide feed; after setting the `static_page` type `in_feed = true` it appears as well.
7. **Locale scope** — Given an entry with `en` published and `fr` draft, and another with `fr` published, When `GET /feed/rss`, Then only the `en` item(s) appear; When `GET /feed/rss/fr`, Then only the published `fr` item appears, `language` = `fr`, the channel title is the `fr` site title (default-locale fallback when missing) and item links start with `/fr/`.
8. **Locale validation** — When `GET /feed/rss/xx` (inactive/unknown), `/feed/rss/EN`, `/feed/json`, or `/feed/rss/fr/abc`, Then 404. `GET /feed/rss/en` (the default) 301s to `/feed/rss`.
9. **Empty locale** — Given active `fr` with no published items, When `GET /feed/atom/fr`, Then 200 and valid XML with zero entries.
10. **Index feed** — Given a blog (index) with two published children and one draft child, When `GET /feed/rss/en/{blog.id}`, Then channel title = the blog's title, link = the blog URL, and only the two published children are items; a child of another blog is absent; `GET /feed/rss/en/{static_page.id}` (non-index), a draft index, a trashed index and a non-existent id all return 404.
11. **Authors/webmaster** — Given `site_settings.editor_id` = a user named `Ed Itor` and `webmaster_id` = `Web Master`, Then RSS `channel/dc:creator` and each item `dc:creator`, and Atom `feed/author/name`, equal `Ed Itor`; **no e-mail address of any user appears anywhere in the XML** (`assertDontSee` on every seeded e-mail). With `editor_id = NULL`, items fall back to the content author's name and Atom to the site title.
12. **Localised title/description/copyright** — Given site title `{en: "Site", fr: "Site FR"}`, subtitle and a copyright field per locale, Then `/feed/rss` shows `Site` and `/feed/rss/fr` shows `Site FR` with matching description and `copyright`.
13. **RSS enclosure** — Given an entry with attachments A (published, `image/jpeg`, 12345 bytes, position 1) and B (position 2), When `GET /feed/rss`, Then that item has exactly **one** `enclosure` with `url` = A's absolute `originalUrl()` (starts with `config('app.url')`, never `http://localhost` hard-coded, no `HTTP_HOST` dependency), `length="12345"`, `type="image/jpeg"`; B is not present.
14. **Atom enclosures** — Given the same data, When `GET /feed/atom`, Then the entry has two `link rel="enclosure"` elements in order A, B with `href`, `type` and `length`.
15. **Enclosure exclusions** — Given an attachment that is unpublished (`is_published = false`), soft-deleted, or external (RSS) / external non-https (Atom), Then it is never an enclosure; an entry with none has no `enclosure` element and the XML stays valid.
16. **Resolved `<cms-media>`** — Given an entry whose body contains `<cms-media id="{A}" size="medium">` and `<cms-media id="999999" size="medium">`, Then in both formats the HTML body (after unescaping) contains an `<img>` with A's `medium` derivative URL as an **absolute** URL, no `<cms-media` text anywhere in the XML, and the response is 200.
17. **Purified bodies** — Given a stored body containing `<script>alert(1)</script>`, `<img src="x" onerror="x()">` and `<a href="javascript:x">`, Then the feed contains none of `<script`, `onerror`, `javascript:` and relative links in the body are absolute.
18. **Blocks in body** — Given a `static_page`-like feed item with a `rich_text` block, Then the block text is in `content:encoded` / `content`, an unknown block type is skipped and the feed is valid.
19. **XML safety** — Given a title `A & B <C> ]]> \x08` and body text with `]]>`, Then the XML parses, the title round-trips as `A & B <C> ]]> ` (control char removed), and `content:encoded` is not a CDATA section.
20. **Caching** — When `GET /feed/rss` twice, Then both return an `ETag`, `Cache-Control: public, max-age=300` and `Last-Modified`; sending `If-None-Match` with the first ETag returns 304 with an empty body; after editing an item the ETag changes. No `Set-Cookie` header is present.
21. **Query budget** — Given 20 items with tags and attachments, Then the feed executes a constant number of queries (assert `<= 8`, not growing with item count; compare 5 vs 20 items).
22. **Discovery links** — Given any public page (page, home, blog, tag, search), When rendered, Then `<head>` contains `<link rel="alternate" type="application/rss+xml" … href=".../feed/rss">` and `type="application/atom+xml"` with `href=".../feed/atom"`; on `/fr/…` the hrefs point to `/feed/rss/fr` and `/feed/atom/fr`; on a blog (index) page the index feeds `/feed/rss/en/{id}` and `/feed/atom/en/{id}` are present as well; the 404 page and draft preview contain none; all attribute values are escaped (a site title with `"` does not break the attribute).

### 5.2 Search and tag archives

23. **Basic search** — Given published entries titled `Apple pie` and `Banana bread`, When `GET /search?q=apple`, Then 200, `theme::content.search_results` is used, `Apple pie` is listed with a link to its URL, `Banana bread` is not.
24. **Columns** — Given content matching only in `subtitle`, only in `meta_description`, only in a translatable custom field (`fields.body`), only in a `rich_text` block, only in a language-neutral field, and only in a tag name, When searching a unique word from each, Then each is found (six distinct assertions); a word present only in a **handle/JSON key** (e.g. `rich_text`, `content_blocks`) matches nothing.
25. **Published filter** — Given matching `draft`, `scheduled`, `expired`, soft-deleted-content and unpublished-sibling-translation rows, Then none is in the results; `fr` draft text is never returned for an `en` query and vice versa.
26. **Locale scope** — Given the word `voyage` published only in `fr`, When `GET /search?q=voyage`, Then zero results; When `GET /fr/search?q=voyage`, Then the `fr` item with a `/fr/…` link; `/en/search` is 404; `/xx/search` is 404.
27. **Multi-term AND** — Given `red apple` in one item and `red pear` in another, When `q=red apple`, Then only the first; terms beyond `cms.search.max_terms` are ignored (assert 6 terms behave as 5).
28. **Validation** — When `q` is missing, Then 200 with the empty form; when `q` is `a` (1 char) or 101 chars, Then 200 with the localised "too short/long" message, **no** query is executed (query log) and the page is not an error; `q[]=x` (array) is treated as invalid, not a 500.
29. **Pagination** — Given 25 matches and `posts_per_page = 10`, Then page 1 shows 10, `?q=x&page=3` shows 5, links keep `q`, `page=4` returns an empty result page (200, "no results"), and `page=0`/`page=abc` fall back to page 1 or a validation message without a 500.
30. **Ordering** — Newest `published_at` first; ties by id desc.
31. **SQL injection resistance** — Given a dataset, When searching each of: `' OR '1'='1`, `"; DROP TABLE contents; --`, `%`, `_`, `\`, `') UNION SELECT email,password FROM users --`, `1 AND SLEEP(5)`, Then every response is 200 within 2 s; `contents`, `content_translations` and `users` still exist with unchanged row counts; no user e-mail or password hash appears in the body; `%` and `_` return only content literally containing those characters (not everything); the executed SQL (via `DB::listen`) contains the search terms **only as bindings**, never inline.
32. **Output escaping** — When `q=<script>alert(1)</script>`, Then the response contains `&lt;script&gt;alert(1)&lt;/script&gt;`, no raw `<script>alert`, and matching titles are highlighted only through server-built `<mark>` around escaped text.
33. **FULLTEXT parity** — (MySQL CI job only, `@group mysql`) Given `cms.search.driver = fulltext`, Then results for the scenarios 23–27 and 31 equal the `like` driver; boolean operators in `q` (`+`, `-`, `*`, `"`, `(`, `<`, `@`) are treated as literals; on SQLite the driver falls back to `like`.
34. **Search throttling** — Given 30 requests/min from one IP, Then the 31st returns 429 with `Retry-After`; a different IP is unaffected; the limit resets after a minute.
35. **Reindex** — Given a translation saved with body `<p>Hello <strong>wor&amp;ld</strong></p>`, Then `search_text` = `Hello wor&ld`; changing the body updates it on save; `cms:search-reindex` rebuilds a manually nulled column; `search_text` is absent from `toArray()` and from every rendered page.
36. **Tag archive** — Given tag `travel` attached to two contents (one with only a draft `en` translation, one published `en` + published `fr`), When `GET /tag/travel`, Then 200, `theme::content.tag`, only the published `en` item is listed, heading = the tag's `en` name; `GET /fr/tag/travel` lists only the `fr` item with the `fr` name (fallback to `en` name, then slug).
37. **Tag 404s** — Given an unknown slug, a tag whose only items are draft/scheduled/expired/trashed, or a tag with items only in `fr`, When requested at `/tag/{slug}` (en), Then 404 and the tag name is not disclosed in the body; `/en/tag/travel` 404s.
38. **Tag pagination** — Given 25 published tagged items and `posts_per_page = 10`, Then `/tag/travel` shows 10, links are `/tag/travel/p2`, `/tag/travel/p3`; `/tag/travel/p3` shows 5; `/tag/travel/p1` 301s to `/tag/travel`; `?page=2` 301s to `/p2`; `/tag/travel/p4` 404s.
39. **Tag links** — Given a page with tags, Then each tag link is `/tag/{slug}` (or `/fr/tag/{slug}`), is generated by `ContentUrl::tag()` and works.
40. **Single visibility** — Static check: `app/Http`, `app/Services`, `app/Actions`, `app/ViewModels` contain no direct comparison of `status` with `published`/`PublishStatus::Published` outside `ContentTranslation::scopePublished()`/`isPublished()`.

### 5.3 Security

41. **Headers present** — Given each of `/`, a content page, `/search?q=x`, `/tag/x`, `/feed/rss`, `/feed/atom`, the 404 page, a media derivative and `/admin/login`, Then every response has `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`; HTML and panel responses carry `Content-Security-Policy`.
42. **CSP content** — Then the public CSP contains `default-src 'self'`, `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'self'`, `form-action 'self'`, `script-src 'self' 'unsafe-eval'` **without** `'unsafe-inline'` for scripts, `frame-src` listing exactly the `cms.embed_hosts` as `https://…`, `img-src` containing `data:` and `https:`; the panel CSP (`/admin/login`, `/livewire/*`) additionally allows inline scripts; local environment adds the Vite origin, production adds `upgrade-insecure-requests`.
43. **HSTS** — Given an HTTPS request with `cms.security.hsts = true`, Then `Strict-Transport-Security` is `max-age=31536000; includeSubDomains`; Given an HTTP request or `hsts = false`, Then the header is absent.
44. **No overwrite** — Given a controller response already setting `X-Content-Type-Options`, Then the middleware does not duplicate or change it; `X-Powered-By` is absent.
45. **Report-only** — Given `cms.security.csp_report_only = true`, Then the header is `Content-Security-Policy-Report-Only` and the enforcing header is absent.
46. **Embed + Alpine compatibility** — Given a page with a `media_embed` block for `https://www.youtube.com/embed/x` and the default theme, Then the iframe `src` host is in `frame-src`; the rendered HTML contains no inline `<script>` (only `<script src="/build/…">`/Vite tags) and Alpine attributes (`x-data`, `@click`) are present, i.e. the markup works under the CSP. A disallowed host (`https://evil.example`) is not rendered as an iframe.
47. **Login throttling** — Given 5 failed admin logins for one email+IP within a minute, Then the 6th attempt with the **correct** password is refused with the throttle message and no session is created; a different email from the same IP is still allowed up to 20 attempts/min per IP, after which every login returns 429; after `travel(61)->seconds()` login works.
48. **Password-reset throttling** — Given 6 reset requests/min from one IP, Then the 7th returns 429; the response body is identical for known and unknown e-mails.
49. **Feed and derivative throttling** — Given 60 feed requests/min, Then the 61st is 429; given 120 derivative requests/min, Then the 121st is 429 (limiter `media-derivatives`); `Retry-After` is present.
50. **Admin audit** — Given the full route list, When requested as a guest, Then no `admin*` route (other than the allow-list) and no Livewire component endpoint returns 200 with admin content; `cms/install`, `install`, `filetree`, `image/browser`, `cms`, `test` return 404 (legacy exposure fixed).
51. **No state-changing GET** — Given the route list, Then no GET route matches the forbidden-verb patterns outside the reviewed allow-list; media cache clearing exists only as an Artisan command / authenticated POST.
52. **CSRF** — Given any non-GET public or admin route (`Route::getRoutes()` with methods POST/PUT/PATCH/DELETE), Then it is inside the `web` group with CSRF verification (a POST without a token returns 419), except documented exemptions (none).
53. **Role enforcement** — Given the matrix in §3.3.2, Then Editors get 403 on every admin-only resource and Admins 200; Livewire calls to restricted actions as an Editor are rejected.
54. **Secure cookies** — Given production config, Then the session cookie is `Secure; HttpOnly; SameSite=Lax`; feed responses set no cookie.
55. **Output escaping static check** — Given `resources/views/themes` and `resources/views/components`, Then every `{!! … !!}` is on an allow-listed `HtmlString`/blocks expression (`$vm->page->fields[…]`, `$blocks`, `$body`, `$render`), and none prints `request()`, `$q`, `$query` or `$tag->slug`; no `DB::raw`, `whereRaw`, `orderByRaw`, `selectRaw`, `havingRaw` or `DB::statement` in `app/Http` interpolates a variable (regex check over `app/` with an allow-list of the constant fragments in §3.2.4).

### 5.4 Seeding, installation and end-to-end

56. **migrate:fresh --seed** — Given an empty SQLite DB with `ADMIN_*` set, When `migrate:fresh --seed` runs, Then it exits 0 and: one `site_settings` row; `languages` has `en` (default, active); 4 content types (`static_page`, `blog_entry`, `blog`, `gallery`) with the flags of spec 01 §4.4 (`in_feed` true only for `blog_entry`); 5 media types; the `link_style` option list; `body`/`description`/`copyright` fields and their assignments; exactly one Admin whose password verifies with `Hash::check`; the demo content exists in `testing`.
57. **Seeder order** — Given a spy on the seeders, Then `DatabaseSeeder` calls them in exactly: `LanguageSeeder`, `SiteSettingsSeeder`, `ContentTypeSeeder`, `MediaTypeSeeder`, `OptionListSeeder`, `FieldSeeder`, `AdminUserSeeder`, `DemoContentSeeder`; `DemoContentSeeder` is skipped when `app()->environment('production')` and not testing.
58. **Idempotency** — Given a migrated, seeded DB, When `db:seed` runs a second and third time, Then the row counts of **every** table are unchanged, ids are stable, `users` still has one Admin, an edited `site_settings.title`, `posts_per_page` and `image_sizes` and an edited field label are **not** overwritten, and no exception is thrown.
59. **Admin seeding rules** — Given `ADMIN_PASSWORD` unset in production, Then `AdminUserSeeder` throws (nothing created); in local/testing it skips with a notice; given an existing Admin it never creates a second.
60. **Migrate fresh repeatability** — When `migrate:fresh --seed` runs twice in a row, Then the second run ends in the same state (counts and natural keys equal); `migrate:rollback` followed by `migrate` succeeds, including the `search_text` migration (SQLite and MySQL).
61. **storage:link & verify-install** — Given `public/storage` removed, When `cms:verify-install` runs, Then it exits 1 and names `storage:link`; after `storage:link` it exits 0 on a freshly seeded DB; with no Admin, a missing default language or an extra `site_settings` row it exits 1 listing each failure.
62. **End-to-end walkthrough (single test file, `EndToEndTest`)** — Given `migrate:fresh --seed` (testing env): (a) `GET /` is 200 with the demo home and the discovery links; (b) the main nav links resolve (each 200); (c) `GET /fr` and `/fr/{page}` resolve for translated content and 404 for untranslated; (d) the blog index lists published entries, paginates and omits the draft/scheduled/expired ones; (e) `/tag/demo` lists exactly the two tagged published items; (f) `GET /search?q=Lorem` finds the block text; (g) `GET /feed/rss` and `/feed/atom` are valid XML and the entry with an attached image has an `enclosure`; (h) the gallery page lists its media and `/{gallery}/view/{id}` renders; (i) a media derivative URL returns an image with `nosniff` and caching headers; (j) a guest hitting `/admin` is redirected to `/admin/login`; (k) the seeded Admin logs in and sees all resources (200) while a seeded Editor gets 403 on Users/Languages/Settings; (l) an Editor creates a published blog entry through the Filament form (`Livewire::test()`), after which the entry appears in the feed, in search, in its tag archive, in the blog index and in the language switcher of its page, and when set to draft it vanishes from all five; (m) a security-header sweep over every URL above passes scenario 41.
63. **Query budget on public pages** — Given the seeded site, Then home, a page, the blog index, search, tag and feed each execute a bounded number of queries (asserted ceilings, e.g. search ≤ 10, tag ≤ 10, feed ≤ 8).
64. **Static checks (`StaticChecksTest`)** — Given the repository, Then: `spatie/laravel-feed` classes are not referenced; no `env()` call exists outside `config/`; no file under `app/`, `database/`, `routes/` references legacy tables or names (`phsite_`, `c_titles`, `c_metadata`, `s_users`, `file_uri`, `site_id`, `cms/install`, `filetree`); every route in `routes/web.php` is declared before the catch-all except the catch-all itself; `search_text` is not in any `$fillable` or view.

---

## 6. Implementation order & done criteria

1. Migration + `BuildSearchText` + `cms:search-reindex` → factories/seeders updated (`DemoContentSeeder` data of §4.5).
2. `ContentUrl` helpers (`search`, `tag`, `feed`) and `FeedLinks`; localised routes.
3. `FeedBuilder`/`FeedRenderer` and controller → scenarios 1–22.
4. `SearchContent`, `SearchController`, `TagController`, theme views `content.search_results` and `content.tag`, the `seo` partial → scenarios 23–40.
5. `SecurityHeaders`, limiters, session/URL/proxy config → scenarios 41–55.
6. Seeder order, `cms:verify-install`, `storage:link` in setup scripts, end-to-end suite → scenarios 56–64.
7. Quality gates: `vendor/bin/pint --format agent`, Larastan clean, `php artisan test --compact` on SQLite and (CI) MySQL 8.

**Done when** every scenario above passes on SQLite and MySQL 8, the cross-cutting checklist of `00-MASTER-PLAN.md` (behaviour checklist, every legacy public feature has an equivalent, no unresolved item from `01-sitemap.md` Observations, `migrate:fresh --seed` yields a working site) is satisfied, and no step introduced a dependency or edited `docs/investigation/`.
