# 00 – Master Plan: phSite CMS → Laravel Rebuild & Seeding

Index and build checklist for rebuilding the legacy CodeIgniter 1.7.3 / PHP 5.6 phSite CMS (last developed 2010) as a modern Laravel app. Every phase links to the spec that holds the detail. Tick boxes as work completes.

> No legacy content is migrated: the old site was a test site. The legacy specs are used for **feature parity and default configuration only**; defaults are created by Laravel seeders (Phase 10).
>
> Source of truth for legacy data structure: `schema.sql` (not the installer SQL, which has drifted – see `02-database.md` §6).
> Most specs were derived from code reading; see "Verification status" at the end before trusting anything marked unverified.

---

## 0. Spec index

| Doc | Topic | Used in phase |
|---|---|---|
| **`07-stack-and-decisions.md`** | **Settled decisions, package choices, simplifications, dev-environment options. Wins over older specs on conflict.** | all |
| `01-sitemap.md` | CMS menu/URL inventory, public controllers, security observations | 4, 8, 9 |
| `02-database.md` | Legacy tables, relationships, gotchas, suggested mapping | 1, 10 |
| `02b-live-data-checks.md` | Live SQL checks run against the Lando DB (reference only, no import) | - |
| `schema.sql` | Legacy DDL (`phsite_` prefix), reference only | 1 |
| `03-auth-and-routing.md` | Login, session, roles, lockout, multilingual routes | 2, 6 |
| `04-custom-fields.md` | Field engine (EAV), validation rules, Laravel design (§8) | 3 |
| `05-content-and-routing.md` | Content types, publishing, parser, themes, feeds, search, Laravel design (§5) | 4, 6, 7 |
| `06-media-and-settings.md` | Index for part 06 + simplified language design | 2, 10 |
| `06a-media-upload-and-cache.md` | Storage layout, upload, thumbnails, cache | 5 |
| `06b-media-scan-exif-external.md` | Directory scan, EXIF/IPTC, external media | 5 |
| `06b2-media-external-edit.md` | External media, edit screen, delete, gotchas | 5 |
| `06c-attachments.md` | Media types, media custom fields, content-media attachments | 3, 5 |
| `06d-site-settings-languages.md` | Site preferences, languages | 2 |
| `06e-user-management.md` | Users, create/forgot password | 2 |
| `06f-laravel-media.md` | Laravel: storage, thumbnails, sync command | 5 |
| `06f2-laravel-metadata-external-attachments.md` | Laravel: EXIF, external URLs, attachments | 5 |
| `06g-laravel-settings-users.md` | Laravel: settings, languages, users, password migration | 2 |

---

## 1. Decisions

Full rationale and package table: `07-stack-and-decisions.md`.

**Settled**
- [x] **Single site.** No multi-site, no `site_id`, no `site_user`. One `site_settings` row.
- [x] **2-letter URL prefixes** (`/fr/`); default locale unprefixed; no legacy URL redirects are needed.
- [x] **Two roles**: `admin` and `editor` (enum on `users`), plain Gates/Policies, no permissions package.
- [x] **Package policy**: Laravel built-ins first, then first-party, then small well-maintained packages (Spatie, Intervention); minimal dependency trees.
- [x] **No data migration.** Existing content, users and media are discarded. Default configuration and starter data come from Laravel seeders (`DatabaseSeeder` and the seeders listed in Phase 10), run by `php artisan migrate --seed`.
- [x] **Modern rebuild, equivalent features**: simplify the legacy design where it was limited by 2010 technology (JSON values instead of EAV rows, translatable JSON labels, materialised paths, no installer).

**Still open** (owner input needed; details in `07` §7)
- [ ] Admin UI: Filament vs custom Blade + Livewire/Alpine.
- [ ] Rich-text editor + media picker.
- [ ] Local dev baseline (SQLite zero-container, Sail, DDEV, Herd, Lando) - `07` §8.
- [ ] Tags: table vs JSON.
- [ ] Per-translation publish status; revisions yes/no.
- [ ] Theme scope: one bundled theme or pluggable themes.
- [ ] Minimum PHP / Laravel versions for the open-source release.
- [ ] Owner questions in `05` §6 and `04` §9.

---

## Phase 0 – Project foundation

- [ ] Choose PHP/Laravel baseline; create the app; MySQL 8 (InnoDB, `utf8mb4`) for production, SQLite allowed for quick local start.
- [ ] Dev environment per `07` §8 (document the zero-container path; add a Sail or DDEV config; Lando stays optional for the owner). Must work on Linux, macOS, Windows/WSL.
- [ ] Pest, Laravel Pint, Larastan, GitHub Actions CI running tests on MySQL.
- [ ] Install only the packages in `07` §2: `symfony/intl`, `spatie/laravel-translatable`, `intervention/image-laravel`, `stevebauman/purify`, `spatie/laravel-feed`; auth starter kit (Breeze or current official kit).
- [ ] Filesystem disks (`media`, derived/cache), queue (database driver), mail.
- [ ] `DatabaseSeeder` skeleton; `php artisan migrate:fresh --seed` must give a working site (Phase 10).
- [ ] CONTRIBUTING/README: setup steps, conventions.

## Phase 1 – Schema & core models
Specs: `02-database.md` §3, §7; `05` §5.2; `04` §8.2; `schema.sql`.

- [ ] InnoDB, real foreign keys, `NULL` instead of the legacy sentinels (`0`, `''`). Use legacy `schema.sql` only as a reference for what data exists.
- [ ] Migrations: `site_settings` (single row), `languages`, `users` (with `role`), `contents`, `content_translations`, `content_redirects`, `media`, `media_translations`, `content_media`, `content_types`, `media_types`, `fields`, `field_assignments`, `option_lists`/`option_list_items`, `tags` (if chosen). Custom field values are JSON columns on `contents`/`content_translations`/`media`/`media_translations`/`users` (`07` §5). No `site_id`, no pivot for users.
- [ ] Polymorphic `fieldable_type`/`fieldable_id` with a morph map (legacy `scope`: `content`, `site`, plus media/user/etc.; see `02-database.md` §1 and `02b`).
- [ ] Eloquent models, relationships, factories, enums (field type).
- [ ] Soft deletes where specified; multi-table deletes in transactions.
- [ ] Indexes: slug per language, `parent_id`, `sort_order`, publish/expiry dates.

## Phase 2 – Auth, users, languages, site settings
Specs: `03-auth-and-routing.md`, `06d`, `06e`, `06g`.

- [ ] Login with session regeneration and throttle by IP+username (legacy lockout is a client cookie counter and bypassable).
- [ ] Standard Laravel password hashing (`Hash::make`, `Password::min(12)`); no legacy SHA-1 hash support is needed. Drop the legacy `alpha_dash`/8-char rules.
- [ ] Forgot password via Laravel reset flow (email-only lookup, single-use token); invitation / set-password on user create; never email plaintext passwords.
- [ ] Roles: `Role` enum (`admin`, `editor`) on `users.role`; Gates `manage-users`, `manage-settings`, `manage-structure` = admin only; editors manage content and media (`07` §3). Enforced server-side. Block demoting/deleting the last admin.
- [ ] User CRUD, profile custom fields, per-user UI language and timezone.
- [ ] Languages: single `languages` table (no `site_id`), names from `symfony/intl`, 2-letter codes, activation rules (block deactivating default or in-use languages), locale fallback (`06-media-and-settings.md` §B–C, as amended by `07`).
- [ ] Site settings: single `site_settings` row via a cached `SiteSettings` accessor (`07` §4): default language, home page, image sizes, theme, paging, translatable site title/subtitle/keywords.
- [ ] Admin UI strings to `lang/{locale}/cms.php` (from `language/*/cms_lang.php`).
- [ ] Do not port the CI session cookie (empty `encryption_key` makes it forgeable, `03` §2.3).

## Phase 3 – Custom field engine
Specs: `04-custom-fields.md` (esp. §8), `06c` §1.

- [ ] Field definitions: type, localized label, list link, required flag, ordering, scope/type assignment.
- [ ] Field types per `04` §1.3.
- [ ] Validation rules stored as JSON, not pipe strings (`04` §8.3); map legacy rules to Laravel rules.
- [ ] Value lists with options and translated labels.
- [ ] Value storage as JSON on the owning row: language-neutral values on the parent, translatable values on the translation row; multi-select as JSON arrays (legacy uses `|`) (`07` §5).
- [ ] Labels via `spatie/laravel-translatable`.
- [ ] One form renderer + save service shared by content, media, user and site scopes.
- [ ] Admin screens: Fields, Value lists, Content types, Media types (`01-sitemap.md` Setup menu).
- [ ] Site-metadata fields and user-profile fields on the same engine (`04` §6).

## Phase 4 – Content management (admin)
Specs: `05` §1–2, §5.1–5.4; `01-sitemap.md`.

- [ ] Content types (page, blog, blog entry, gallery) and `s_types` flags (`05` §1.2).
- [ ] CRUD with per-language title, slug, subtitle, keywords; slug generation and uniqueness (`05` §1.5).
- [ ] Hierarchy (`parent_id` NULL for roots) and ordering (`sort_order`).
- [ ] Publish flag, created date, expiry date (`05` §2.2). Legacy has no revisions (`05` §2.4); decide whether to add.
- [ ] Home page designation (`05` §1.6).
- [ ] Delete / bulk delete in transactions with clean-up (`05` §2.5).
- [ ] WYSIWYG editor and image picker (replaces `image/browser`, `filetree`).
- [ ] Authorisation via `ContentPolicy`: admins and editors may manage content.

## Phase 5 – Media library & attachments
Specs: `06a`, `06b`, `06b2`, `06c`, `06f`, `06f2`.

- [ ] Upload with MIME/extension/size validation; directory-aware paths (`06a` §1).
- [ ] On-demand thumbnails/resizes via `intervention/image-laravel` (own `media` table, not spatie/medialibrary) with cache; configurable sizes; cache clearing via POST (legacy `cms/media/cache` and `reset_cache` are GET).
- [ ] EXIF/IPTC extraction service (`06f2` §1).
- [ ] External URL media (video/embeds); first read `is_video_link()` / `external_player()` (`06b2`).
- [ ] Directory sync Artisan command replacing `cms/media/scan` (legacy returns 500; reproduce first) (`06f` §3).
- [ ] Media edit/delete with per-language metadata and custom fields.
- [ ] Content-media attachments: attach, detach, reorder (`06c`, `06f2` §4).
- [ ] Block path traversal (legacy `filetree` and `image/*` accept client paths without auth).

## Phase 6 – Public routing & rendering
Specs: `05` §3–4, §5.3, §5.5, §8; `03`.

- [ ] Locale-prefixed routes plus catch-all slug resolver replacing `Parser::_parse_uri()`; nested paths.
- [ ] Slug redirects for renamed pages via `content_redirects` (`05` §5.2). Reserve 2-letter locale codes and route words from page slugs. No legacy URL redirects.
- [ ] Proper 404 handling (legacy `/fra` hangs, `05` §3.6).
- [ ] Blog index pagination, gallery rendering, attachment partials (`05` §3.5).
- [ ] Menus / nested navigation (`05` §5.4).
- [ ] Theme: Blade port of `views/themes/clean/*`, helper replacements (`05` §4.2–4.5), preserved view variables (`05` §4.3).
- [ ] Locale fallback for missing translations; shared language switcher.

## Phase 7 – Feeds & search
Specs: `05` §3.7–3.8, §5.6.

- [ ] RSS and Atom per language (`feed/rss/{lang}`, `feed/atom/{lang}`) using `spatie/laravel-feed` (verify per-locale support, `07` §6).
- [ ] Search over titles, field values and tags with bound parameters (legacy concatenates SQL; `REGEXP [[:<:]]` breaks on MySQL 8).
- [ ] Keyword/tag listing pages.
- [ ] Optional: XML sitemap (`cms/content/site_map` was a 404 in legacy).

## Phase 8 – Admin shell & UX
Specs: `01-sitemap.md`, `03`.

- [ ] Menu equivalent to the legacy Content / Media / Setup / Users menus; Setup and Users visible to admins only. Build with the admin UI chosen in `07` §7.
- [ ] Dashboard and flash messages (legacy `session.message`).
- [ ] No public installer (legacy `cms/install` is unauthenticated and reachable).

## Phase 9 – Security hardening
Specs: `01-sitemap.md` Observations, `02-database.md` §6, `03`.

- [ ] CSRF on all state changes; no state-changing GET.
- [ ] Authorisation on every admin, image and file-browser endpoint.
- [ ] Bound parameters only; output escaping (replaces `global_xss_filtering`).
- [ ] Upload hardening, rate limiting, secure cookies, HTTPS, security headers.
- [ ] A feature test for each item above.

## Phase 10 – Seeders & initial setup
Specs: `07-stack-and-decisions.md` §9; defaults taken from the legacy installer/live settings (`02-database.md`, `05` §1.2, `06d`, `06c` §1).

No data import. Defaults live in seeders so a fresh install is usable. Seeders are idempotent (`updateOrCreate` on a natural key) so they are safe to re-run in production.

- [ ] `DatabaseSeeder` calls the seeders below in order; local-only seeders run only when `app()->isLocal()`.
- [ ] `LanguageSeeder`: default language from `config('app.locale')` (`en`), `is_default`, `is_active`.
- [ ] `SiteSettingsSeeder`: the single `site_settings` row (theme, timezone, default locale, posts/thumbs per page, `image_sizes` `{thumb:120, small:255, medium:480, large:795}`, default site title).
- [ ] `ContentTypeSeeder`: the four legacy types (static page, blog entry, blog, gallery) with their flags and templates (`05` §1.2, §5.1).
- [ ] `MediaTypeSeeder`: media categories (image, audio, video, text, application) (`06c` §1).
- [ ] `FieldSeeder`: starter custom fields (Body, Description, Copyright) and their assignments to types.
- [ ] `AdminUserSeeder`: first admin from `.env` (`ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`); no hard-coded credentials; skip if any admin exists; fail loudly in production if the password is unset. Alternative: an `app:create-admin` Artisan command.
- [ ] `DemoContentSeeder` (local/testing only): a few pages, a blog and a gallery with sample media, so the front end and tests have data.
- [ ] Model factories for content, media, fields and users for tests.
- [ ] Test: `migrate:fresh --seed` then the public home page and admin login work.

---

## Cross-cutting acceptance checklist
- [ ] Behaviour checklist in `05` §5.7 passes as automated tests.
- [ ] Every legacy public feature (`01-sitemap.md`) has an equivalent.
- [ ] No security issue from `01-sitemap.md` Observations remains.
- [ ] `migrate:fresh --seed` yields a working site: admin login, default language, content types, media types, settings.
- [ ] Decisions in section 1 recorded.

## Legacy bugs not to reproduce
- `content_model::get_other_langs()` queries a non-existent column; `list_media()` sorts by a quoted literal.
- Lockout counter stored in the client cookie; password rules reject short or special-character passwords.
- Raw SQL concatenation in search, media listing and attachments.
- Non-transactional deletes leave orphans.
- `cms/media/scan` returns 500; `cms/content/site_map` returns 404.

## Verification status
- Mostly code reading. Not exercised live: POST flows, uploads, media scan, EXIF/IPTC, non-admin permissions, unauthenticated `filetree`/`image`.
- Still to check: `is_video_link()` / `external_player()`, `c_metadata.value` encoding, the scan 500, and slug-collation effects when moving from `utf8_general_ci` to `utf8mb4`.
- Per-part open items sit at the end of each spec and in `02-database.md` §8.
