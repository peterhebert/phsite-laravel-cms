# 06 – Media Library, Attachments, Site Settings, Languages & Users (index)
> **Rebuild decisions (see `07-stack-and-decisions.md`, which wins on conflict):** single site, so the `site_languages` table below becomes a plain `languages` table **without `site_id`** (unique on `code` and `url_prefix`); URL prefixes are **2-letter** (open question F.1 and F.3 are answered); `users.role` enum replaces `site_user`; settings are one `site_settings` row.

> **No data migration (see `07-stack-and-decisions.md` §9):** legacy content is discarded; any "Data migration", "Migration:", "legacy password migration" or import steps in this file are reference only. Defaults are created by Laravel seeders.



Legacy CodeIgniter 1.7.3 / PHP 5.6. Table names are written without the `phsite_` prefix. This spec is split into several files so each stays readable.

| File | Contents |
|---|---|
| `06a-media-upload-and-cache.md` | Storage layout, admin screens, upload and validation, thumbnails, cache |
| `06b-media-scan-exif-external.md` | Directory scan/sync, EXIF/IPTC extraction and column mapping |
| `06b2-media-external-edit.md` | External media, edit screen, delete, gotchas |
| `06c-attachments.md` | Media types and custom fields, `r_attachments`, gallery and file-field consumption |
| `06d-site-settings-languages.md` | Every `s_site_prefs` setting, language activation |
| `06e-user-management.md` | User CRUD, roles, `r_sites_users`, forgot-password flow |
| `06f-laravel-media.md` | Laravel design: local file storage, thumbnails, `media:sync` directory sync command |
| `06f2-laravel-metadata-external-attachments.md` | Laravel design: EXIF/IPTC extractor, external URL media, polymorphic custom fields, attachments pivot |
| `06g-laravel-settings-users.md` | Laravel design: settings, languages, users, password migration and reset |

Note: the section "Suggested Laravel architecture (summary and simplified language design)" below supersedes the languages design in `06g` section 2.

Related: `01-sitemap.md`, `02-database.md`, `04-custom-fields.md`.

## Key findings
1. **Folders are the disk.** `c_media.file_uri` is relative to `MEDIA_PATH_ORIG` (`/media/originals`). There is no folder table. Local vs external is only `c_media.external`.
2. **Scan = register.** `list_files()` inserts `c_media`, `c_titles` and `c_metadata` rows for every untracked file. It is also triggered by merely opening the upload page. It never prunes missing files.
3. **Upload validation is by extension only**, from `config/mime_info.php`, with no path-traversal guard and 0777 folders. Active types such as `js` and `swf` are allowed.
4. **Metadata extraction.** `getimagesize` + `iptcparse` (IPTC), `exif_read_data` (`DateTimeOriginal` -> `c_media.date_created`) and `exif_imagetype` (buggy: undefined `$filename`). IPTC fills `c_titles.title`/`keywords`, plus `c_metadata` for seven named fields. That only happens if those fields are assigned to the media type. EXIF, dimensions and size are not otherwise stored.
5. **Media type link is by name:** the MIME category is matched to `s_types.type_uri_name` (scope media). Custom fields attach through `r_fields` (scope types) and values live in `c_metadata` (scope media). No media metadata exists in the live DB.
6. **Attachments** (`r_attachments`) have no ordering, caption or uniqueness. The caption shown is the media item's own title/fields. Galleries merge attachments with a directory listing from a `directory` field.
7. **Site preferences** cover home page, theme, timezone, default language and content type, webmaster/editor, pagination (`limit_posts`, `limit_thumbs`) and four image sizes. They do **not** include date formats, media paths or upload size. Languages are activated globally via `ISO_639_LANG.activated`.
8. **Users:** the only role is `r_sites_users.admin`. It is enforced only in the UI, so privilege escalation by POST is possible. No delete action exists. Forgot-password overwrites the password immediately with a weak 8-char random value and mails it in plain text, with no token.
9. **Environment:** `media/originals/` is missing in this checkout, a probable cause of the 500 on `cms/media/scan`.

## Suggested Laravel architecture (summary and simplified language design)

Detail per area is in `06f`, `06f2` and `06g`. This section consolidates them and **replaces the language design in `06g` section 2** (which proposed seeding a full `languages` table from `ISO_639_LANG`). Proposal only; nothing here has been built or tested.

### A. Overall structure

| Concern | Laravel design |
|---|---|
| Media files | `Storage::disk('media')`, `media` + `media_translations` tables, `media:sync` command (`06f`) |
| Metadata / external / attachments | `MediaMetadataExtractor`, `VideoEmbedResolver`, `field_values`, `content_media` pivot (`06f2`) |
| Settings | one `sites` row + typed `SiteSettings`, Gate `manage-settings` (`06g` s1) |
| Users | `users` + `site_user.role`, `UserPolicy`, Laravel password reset (`06g` s3-5) |
| Languages | `site_languages` table + `symfony/intl` (below) |

Suggested layout:
```
app/Models/            Site, SiteLanguage, Content, ContentTranslation, Media, MediaTranslation, Field, FieldValue
app/Services/          LanguageRegistry, TranslationResolver, MediaUploader, MediaRegistrar, MediaMetadataExtractor, ImageConversionService
app/Http/Controllers/Admin/   SiteSettingsController, LanguageController, MediaController, UserController ...
app/Rules/             ActiveLanguage, MediaDirectory
app/Policies/          UserPolicy, MediaPolicy
app/Console/Commands/  MediaSync, MediaClearCache
```

### B. Simplifying languages

Legacy problems (`06d`, `02-database.md` 3.5, `04`, `05`): a 6,855-row `ISO_639_LANG` table with no PK, a global `activated` flag, a two-step find-then-tick UI, no guard on deactivating the default language, no fallback, and URLs that only get a language prefix when 2+ translations exist.

**Principle: the list of languages is reference data that already ships in a library; the database stores only which ones this site uses.**

Require `symfony/intl` explicitly and use `Symfony\Component\Intl\Languages`:
- `Languages::exists($code)` validates a code.
- `Languages::getName($code, 'en')` gives the English name; `Languages::getName($code, $code)` gives the native name (replaces `Ref_Name` / `Native_Name`).
- `Languages::getNames('en')` feeds the "add language" picker.
- `Languages::getAlpha3Code('fr')` / `getAlpha2Code('fra')` convert between ISO 639-1 and 639-3 (legacy migration, `hreflang`).
- Limit: it covers the languages in ICU/CLDR (hundreds), not all ~7,000 ISO 639-3 codes. That is enough for a CMS; live data only activates `eng`.

**Table (no seed):**
```php
Schema::create('site_languages', function (Blueprint $t) {
    $t->id();
    $t->foreignId('site_id')->constrained()->cascadeOnDelete();
    $t->string('code', 8);                      // 'en', 'fr', 'pt_BR'; validated with symfony/intl
    $t->boolean('is_default')->default(false);
    $t->boolean('is_active')->default(true);    // false = hidden publicly, content kept
    $t->unsignedSmallInteger('position')->default(0);   // switcher order
    $t->string('url_prefix', 8)->nullable();    // null for the default language
    $t->timestamps();
    $t->unique(['site_id', 'code']);
    $t->unique(['site_id', 'url_prefix']);
});
```
- One default per site, enforced in `LanguageRegistry::makeDefault()` inside a transaction. `sites.default_locale` is then derived, not a second copy.
- **No name columns.** `LanguageRegistry` combines the row with `symfony/intl` and caches the result per site.
- Rule `ActiveLanguage`: `Languages::exists()` when adding; `Rule::exists('site_languages','code')->where('site_id',$id)->where('is_active',true)` when saving content.
- Admin UI: **one page** listing the site's languages (reorder, active toggle, default radio, remove) plus one searchable "Add language" select from `Languages::getNames()` minus those already added. This replaces the find-then-tick form.

### C. Simplifying activation / deactivation

| Action | Rule |
|---|---|
| Add | Insert a row; no data is created. A page is "translated" once a `content_translations` row exists |
| Deactivate (`is_active = false`) | Not allowed for the default. Content, field values and media metadata are **kept**. Public routes for it 404 and it leaves the switcher; admins can still edit it. Reactivating restores everything |
| Remove | Only when it has no translations, no user uses it, and it is not default; otherwise offer deactivate, or delete translations after confirming the count |
| Change default | Atomic swap; the new default must be active and has no URL prefix |
| User UI language | Separate from content languages: `users.locale`, limited to locales with `lang/{code}/cms.php` |

This removes the legacy failures where `/fra` hung and `/deu` returned a 500 for a code that was in the master list but had no language folder.

### D. Translations of content and media metadata

One pattern everywhere: **a structural row plus one translation row per locale**, with a single fallback rule.

| Data | Structure (language-independent) | Per-locale data |
|---|---|---|
| Content | `contents` (parent, type, position, status, dates) | `content_translations` (title, subtitle, slug, path, tags), unique `(content_id, locale)` |
| Media | `media` (path/url, mime, size, dimensions, sha1, poster) | `media_translations` (title, slug, subtitle, tags), unique `(media_id, locale)` |
| Custom field values | `field_values` | `locale` column; non-translatable fields store `''` once |
| Field / type / list labels | `fields.label`, `content_types.label`, `option_list_items.label` | JSON keyed by locale (replaces `s_labels`) |
| Site title, subtitle, keywords | `sites` | `site_translations` (replaces `c_titles` scope `site`) |
| Site metadata fields | `field_values` with `fieldable_type = site` | same as content |

Rules:
1. **One fallback chain** in `TranslationResolver`: requested locale -> site default locale, for titles, field values, labels and media captions. A site setting chooses between 404 and "show the default with a notice" for pages with no translation.
2. **Media metadata:** `media_translations.title` is seeded in the default locale from IPTC or the file name (`06f2`); other locales are filled on demand. IPTC-derived fields are stored in the default locale if translatable, else once language-independent.
3. Admin lists show a badge per active language for whether a translation exists.
4. Creating a translation pre-fills the default-locale values as a draft (legacy created an empty row).
5. Deactivating a language never deletes translations (see C).
6. Per-language publish status is an owner decision (`05` open question 1); `content_translations.status` can be added later without changing the above.

### E. Legacy data migration (languages)
1. Read languages with `activated = 1` (live: `eng`) plus any code present in `c_titles`, `c_metadata`, `s_labels` or `r_list_vals`; report codes found in data but not active.
2. Map each code with `Languages::getAlpha2Code($iso3)`, falling back to the 3-letter code if `Languages::exists` agrees. Keep a `legacy_code => code` map and use it for every table.
3. Create `site_languages` (default = `s_site_prefs.default_lang`), then import translations with the mapped `locale`. `''` stays `''`.
4. Merge `s_labels` rows into the JSON `label` columns, grouped by `(scope, rel_id)`.
5. Redirect legacy `/eng/...` and `/fra/...` URLs to the new prefix scheme (`05` section 5.3).
6. Do not import `ISO_639_LANG`.

### F. Open questions for the owner
1. Keep 3-letter URL prefixes (`/fra/`) or move to 2-letter (`/fr/`)? `url_prefix` supports both.
2. Are languages missing from ICU/CLDR ever needed? If so, allow a custom row with a manually entered name.
3. Per-site languages (proposed) or one global list? The legacy used one global list for a single site.

## Verification status


Everything was derived from reading code. No POST, upload or live REA capture was performed (REA's browser is blocked, see `01-sitemap.md`). Open items are listed at the end of each part file; the main ones are reproducing the scan 500, a real upload test, an IPTC sample, reading `is_video_link()`/`external_player()`, and checking non-admin permissions.
