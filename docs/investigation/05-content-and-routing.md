# 05 – Content Lifecycle & Public Frontend Rendering
> **Rebuild decisions (see `07-stack-and-decisions.md`, which wins on conflict):** single site (ignore `site_id`/`sites`); 2-letter locale URL prefixes (`/fr/`, default locale unprefixed; `eng` -> `en`); two roles only (`admin`, `editor`); prefer simple Eloquent/JSON over custom engines. In section 5, read `site_settings` as one row and drop `Site::current()`.

> **No data migration (see `07-stack-and-decisions.md` §9):** legacy content is discarded; any "Data migration", "Migration:", "legacy password migration" or import steps in this file are reference only. Defaults are created by Laravel seeders.



Legacy CodeIgniter 1.7.3 / PHP 5.6. Paths are relative to `system/application/` unless noted. Table names are written without the `phsite_` prefix. Evidence labels: **[live]** observed on `legacy.lndo.site`, **[code]** read from source, **[inferred]** deduced from code and live behaviour but not isolated by a test.

## How this was gathered
- **Code read:** `controllers/parser.php`, `controllers/cms/content.php`, `models/content_model.php` (all in full), `libraries/MY_Controller.php`, `libraries/MY_Model.php` (language, type, title, search and keyword functions), `libraries/MY_Pagination.php`, `models/site_model.php`, `models/file_model.php::find_media_by_uri`, `controllers/feed.php`, `controllers/search.php`, `helpers/phsite_helper.php` (`convert_uri`, `build_menu`, `csv_normalize`, `sort_array_multi`), `config/routes.php`, the `clean` theme views, `views/feeds/rss.php`, `views/display.php`. Theme file lists of `clean` and `simple_em` were diffed by name only; `simple_em` contents were not compared line by line.
- **Live:** read-only `curl` requests plus read-only SQL via `lando mysql`. **REA's browser was not used** (same blocker as `01-sitemap.md`). The only POST was the public search form. **No admin save, sort, publish or delete was run**, so the admin write paths are code reading.
- Some `lando mysql` queries hung or returned nothing, so the `fra`/`deu` language rows were not read from the database.

## Live data snapshot [live]
`s_types`, content scope (all four have `is_index = 0`, `parent_type = 0`):

| type_id | type_uri_name | index_home | index_rss | menu_children |
|---|---|---|---|---|
| 1 | static_page | 0 | 0 | 1 |
| 2 | blog_entry | 0 | 1 | 0 |
| 3 | **blog** (the "blog index") | 0 | 0 | 0 |
| 4 | gallery | 0 | 0 | 0 |

`index_home = 0` / `index_rss = 0` mean *omit* (section 1.2). Live values differ from the installer seed (seed: `blog_entry` `index_home = 1`, `menu_children = 1`).

`c_content`: 8 rows, all `static_page`, `publish = 1`, `show_in_nav = 1`, `date_end_expiry = NULL`. Ids 1, 2, 3, 4, 8 have `parent_id = 0`; ids 5, 6, 7 are children of id 2 (Development). `sort_order` is 0 except id 4 (= 3). `s_site_prefs`: theme `clean`, `default_lang = eng`, `home_content_id = 1`, `limit_posts = 10`. Only `eng` is activated. There is **no blog, blog entry or gallery content**, so those code paths were not exercised live.

## Live URL checks [live]

| Request | Result |
|---|---|
| `/` | 200, title "phSite CMS" (content 1 rendered with the `static_page` template) |
| `/development`, `/eng/development` | 200 "Development \| phSIte CMS" |
| `/development/installation` | 200 "Installation", although Installation (id 4) is **not** a child of Development |
| `/installation`, `/features/file-structure`, `/resources/file-structure`, `/file-structure` | all 200; File Structure really lives at `development/file-structure` |
| `/development/p2` | 200 (page 2 of an empty child list is not a 404) |
| `/nonexistent-page` | 404 using the theme `error_404` view |
| `/fra/features`, `/deu/features` | 404 |
| `/deu` | 500: `Unable to load the requested language file: language/deutsch/calendar_lang.php` (the code exists in `ISO_639_LANG`, there is no language folder for it) |
| `/fra` | **hangs**: Apache log shows `PHP Fatal error: Maximum execution time of 91 seconds exceeded in system/database/DB_driver.php line 1236`. `francais/` language files exist and parse, so the language loads; the hang is a runaway query loop (mechanism in 3.6) |
| `POST /search` (`search-text=development`) | **500**: `Table 'lamp.c_metadata' doesn't exist` |
| `/search/k/test` | **500**: `Table 'lamp.c_titles' doesn't exist` |
| `/feed/rss/eng`, `/feed/rss/eng/id/2` | 200 |
| `/feed/atom/eng` | 200 `application/atom+xml`, valid feed with **zero entries** (only `blog_entry` has `index_rss = 1`, and none exist) |

Rendered `/development` [live]: breadcrumb `Home : Development` (current page is a link); sidebar `<h4>` = site title with a two-level menu nesting File Structure / Resources / Screencasts under Development; "phSite CMS" (the home page) is still listed in the menu; meta `dcterms.issued = 2010-04-23` although `c_content.date_created = 2010-04-24`; site-wide RSS and Atom `<link rel="alternate">` tags; `dc.creator`, `Keywords`, `Description`.

---

## Key findings (read these first)
1. **Type behaviour is data, not code.** No PHP branches on `static_page`, `blog_entry`, `blog` or `gallery`. A type contributes (a) the theme template named after `type_uri_name`, (b) five flags on `s_types`, (c) its assigned custom fields. The "blog index" type is named **`blog`**, not `blog_index`.
2. **There is no stored URL path.** Slugs live per language in `c_titles.uri_title`; the full URL is rebuilt on every call by `generate_uri()` walking `parent_id`. No `uri` or `uri_path` column exists.
3. **The parser does not enforce the parent chain.** Each URL segment is looked up independently by slug, so wrong-parent URLs resolve (duplicate-content URLs). Confirmed live.
4. **`date_end_expiry` never hides content.** It only feeds a `<meta http-equiv="expires">` tag and two template variables. A future `date_created` is not checked either. No scheduled publishing.
5. **`publish` (0/1) is the only visibility switch** and it is applied inconsistently (section 2.1).
6. **`generate_uri()` loops forever** when an ancestor's `c_titles` row is missing in the language being used. `GET /fra` (a language code with no translations) hits PHP's 91 s execution limit inside the DB driver [live, Apache log]; the attribution to the `generate_uri()` loop is inferred (3.6). Any 3-letter code present in `ISO_639_LANG` is accepted as a language prefix whether or not it is activated.
7. **Public search and keyword search fail in this environment**: raw SQL uses unprefixed table names and `config/database.php` has no `swap_pre`, so `phsite_` is never added. This **corrects `02-database.md` section 6 item 14**, which assumed CI's prefix swapping covers raw SQL.
8. `home_content_type` (site preference) is stored and edited but **never read on the public side**; `omit_id` is set but **never used**, so the home page stays in the menu (visible live).
9. Themes echo database values **without escaping** and call CodeIgniter internals (`$this->lang`, `$this->pagination`, `$this->Site_model`) from inside views.
10. All translations share one `c_content` row, so parent, publish, sort order, dates and type cannot differ per language.

---

## 1. Content types & hierarchy

### 1.1 The four types

| type_uri_name | Template | Role | What makes it different [code] |
|---|---|---|---|
| `static_page` | `static_page.php` | Ordinary page | Title, subtitle, `$content['body']`, attachments, sibling menu. `menu_children = 1` so children appear nested in menus. Children are loaded but the template ignores them. |
| `blog_entry` | `blog_entry.php` | A post inside a blog | Previous / index / next links from the sibling `$menu`; byline from `author` + `date_created`; keyword links; sidebar "recent content". |
| `blog` | `blog.php` | Blog index | Lists **children newest first, paginated** (`limit_posts` per page, URL suffix `/p{n}`); shows each child's `excerpt` field, else its `body`; sidebar recent + siblings. |
| `gallery` | `gallery.php` | Thumbnail grid | Merges `$attachments` (c_media via `r_attachments`) with `$content['dir_listing']` (from a `directory` custom field) into `<ul class="thumbnails">`; each thumb links to `{resource_uri}/view{file_uri}` (3.5). |

Non-type templates: `home.php` (auto home), `media.php` (attachment viewer), `search_results.php`, `error_404.php`. If `themes/{theme}/{type_uri_name}.php` is missing, the controller falls back to `views/display.php` (`parser.php` 192-196), so a new content type needs a template with exactly its `type_uri_name`. The template name comes from `s_types.type_uri_name` via `load_type()` (`parser.php` 430-433), not from the denormalised `c_content.type_uri_name`.

### 1.2 Flags on `s_types`

| Column | Semantics [code] | Read by |
|---|---|---|
| `is_index` | 1 = listing parent (blog). Effects: (a) its children get a **date segment** in their URL (`blog/2010-05-02/post`, 1.5); (b) `syndication_rss` / `syndication_atom` links are added to `$content` (`parser.php` 528-531); (c) index types are excluded from the parent dropdown of types with no `parent_type` | `generate_uri`, `_prepare_view`, `get_parents_dropdown`, `list_index_types` |
| `parent_type` | Limits the parent dropdown to content of that one type; `0` = any non-index content. Forced to 0 when `is_index = 1` (`setup.php` 1856-1858) | `get_parents_dropdown` |
| `index_home` | **Inverted:** `0` = omit the type from the auto home "recent" list (`omit_types_home`) | `Parser::_recent` (home only) |
| `index_rss` | **Inverted:** `0` = omit from RSS/Atom (`omit_types_rss`) | `Feed::index` |
| `menu_children` | 1 = children of this type's items are nested in menus (depth 2) | copied onto each row; `build_menu` |

Gotcha: `list_content()` fills `type_label`, `index_home`, `index_rss`, `menu_children` only when the join to `s_labels` (scope `types`) finds a row **in the requested language**. A type with no label in that language leaves those keys unset and `build_menu` reads an undefined index. The rebuild must not couple structural flags to a translation row.

Live: all four types have `index_home = 0`, so the auto home would list nothing; it is unused because `home_content_id = 1`.



### 1.3 Parent / child nesting (`c_content.parent_id`)
- `0` = site root, otherwise the parent's `content_id`. Any depth. No foreign key, no cycle check.
- **Edit form** (`content.php` ~718): "Site root" plus (a) all content of `parent_type` if the type sets one, else (b) all content in the editing language except itself, its descendants, its direct children and any `is_index` content. The query joins `c_titles` on the editing language, so **content without a title in that language is never offered as a parent**.
- **Server validation** is only `required|is_natural` (`content.php` 927). A forged POST can create cycles or point at a missing row; the dropdown filter is not enforced server-side.
- Deleting a parent does not delete or re-parent its children (2.4).
- **Menus** [code]: `menu` (sidebar) = **siblings of the current page** (same `parent_id`), recursive; if the page has a parent, the current page is skipped (`$skip`). `menu_title` = site title for root pages, else the parent title; `parent_title` is only set on the multi-segment path, so it is empty for a child reached by a single-segment URL. `top_menu` (all top-level pages) is computed on every request but **no theme view reads it**.
- `build_menu()` shows an item only if `title != ''`, `show_in_nav == 1` and it is not the skipped id. It nests children only when that item's `menu_children == 1`, it has children and `current_level < 2`.

### 1.4 Ordering (`c_content.sort_order`)
- Unsigned int, NULL allowed; the edit form turns blank into `0`.
- Menus sort `sort_order asc, title asc`. Blog children, "recent" and feeds sort by date descending. The SQL `ORDER BY` is only a first pass; the real order is applied in PHP by `sort_array_multi()`, which builds an `array_multisort(...)` string and `eval()`s it. Replace it in the rebuild.
- `blog_entry` previous/next links use the **sibling menu order** (sort_order, title), not date order.
- **Sort screen bug [code]:** `cms/content/sort_content/id/{parent}/lang/{iso}` posts inputs named `order[]`, but `_process_sort()` reads and validates `sort_order` (`content.php` 1536, 1544), and `update_order()` never reports failure (`$errors` is never filled). By code reading this screen **cannot save**, the same naming mismatch as in `04-custom-fields.md` section 7 item 3. Live values (all 0 except one 3) fit but do not prove it. Not tested (no POST).
- Rebuild: one integer `position` per parent, renumbered by a reorder endpoint.

### 1.5 Slug and URL generation

**Slug** (`MY_Model::update_title()` (line 924 at HEAD `527a744`)): every title save sets `uri_title = convert_uri($title, URI_SEPARATOR)` with `URI_SEPARATOR = '-'`. `convert_uri()` (`phsite_helper.php` 161-188) maps a hard-coded list of accented Latin letters to ASCII, lower-cases, replaces each run of characters outside `[A-Za-z0-9]` with `-`, then trims `-`.
- **Regenerated on every save**: renaming a page changes its URL with no redirect or history.
- **Not unique** (not per parent, not per language). Two siblings with the same title both match and the parser takes `results[0]`.
- A title with no Latin letters or digits (Cyrillic, CJK, Arabic) yields an empty slug and an unreachable page [inferred from the regex].
- Stored **per language**: each `c_titles` row has its own `uri_title`.

**URL building** (`Content_model::generate_uri()`, lines 809-905), public mode (`link_mode = 0`), content `X` in language `L`:
1. Count `c_titles` rows for X into `lang_mode`.
2. Load X; if its parent's type has `is_index = 1`, keep X's `date_created` (first 10 chars).
3. Start with X's `uri_title` in `L`; if the parent is an index, append the date segment.
4. Loop up the tree loading each parent **with its title in `L`**, appending its `uri_title`, until `parent_id = 0`.
5. Reverse, join with `/`; if `lang_mode > 1` prefix `{L}/`.

Consequences:
- **The language prefix appears only when the item has two or more translations**, in every language including the default. It is not a site-wide setting, so URLs are not stable if a translation is later added or removed.
- Blog entry URL when the blog type has `is_index = 1`: `/[lang/]blog-slug/2010-05-02/entry-slug`. The parser strips the date back out and uses it as a filter (3.2). **Live, `blog` has `is_index = 0`, so no date segment is produced.**
- **Infinite loop:** if the parent's title row for `L` (or the parent row) does not exist, the `do...while ($parent > 0)` query returns nothing, `$parent` never changes, and the loop never ends (lines 875-889). See 3.6.
- Admin mode (`link_mode = 1`) returns `cms/content/edit/id/{id}/lang/{iso}`.

### 1.6 Home page designation
- `s_site_prefs.home_content_id`: `0` = auto-generate, otherwise a content id (Setup form `setup.php` 85-100 lists top-level titles).
- `/` runs `Parser::_home()`: if `home_content_id > 0` and the row exists (`content_exists()`, **no publish check**) that content is rendered with **its own type's template** (no redirect, despite the comments). Live: `/` shows content 1.
- Otherwise `themes/{theme}/home.php`: `recent` = published content of types not omitted by `index_home == 0`, newest first, `limit_posts` per page, paginated `/p{n}`; `menu` = full recursive tree via `get_descendant_content()`; `site_other_langs` = links to every language that has any `c_titles` or `c_metadata` row.
- The home page is **not removed from navigation**: `omit_id` is assigned (`parser.php` 122, 126, 697) but no query reads it.
- A deleted home page leaves `home_content_id` dangling; `content_exists()` then fails and the auto home renders.

---

## 2. Publishing & status workflow

### 2.1 States: only `publish` (0/1)
There is no draft / scheduled / archived state. "Draft" = `publish = 0`. New content: the Publish and Show-in-nav dropdowns list "Yes" first, so a new item defaults to published and in the menu [inferred from `form_dropdown` with an empty selected value].

Where `publish` is checked on the public side [code]:

| Path | Checks `publish = 1`? |
|---|---|
| URL resolution `find_by_uri()` | **Yes**, every segment, so an unpublished page is a 404 **even for a logged-in admin** (there is no preview) |
| Children / menus / recent / feeds (`list_content`, `get_descendant_content` when `link_mode = 0`) | Yes |
| Menu visibility | Also needs `show_in_nav = 1` (`build_menu`) |
| **Home page** (`home_content_id`, `content_exists()` / `load_content()`) | **No**: an unpublished home page still renders at `/` |
| **Parent chain** in `generate_uri()` | **No**: an unpublished parent's slug still appears in children's URLs; a single-segment URL for a published child under an unpublished parent resolves, a multi-segment one does not |
| **Other-language links** (`get_other_lang_ids`) | **No** |
| **Attachments** on a page (`list_attachments` / `_attachment_info`) | **No**: `c_media.publish` is ignored, so unpublished media still shows on pages and galleries. Only the media view URL checks it (`find_media_by_uri(TRUE)`) |
| **Search** (`search()`) | **No**: unpublished titles appear in public results |

Admin bulk actions (`content.php` `_process_manage()`): checkbox list `select[]` + `action` = `delete` (needs `confirm = 1`, otherwise a confirmation form is shown), `publish`, `unpublish`, `show` (`show_in_nav = 1`), `hide`. Implemented with `or_where('content_id', ...)` + one UPDATE. All translations of the item change together.

### 2.2 Dates

| Column | Behaviour [code] |
|---|---|
| `date_created` | MySQL `date` (time part dropped). Blank on first save = now. Form label is "Start date" (`date_created_start`) but it is **never compared to the current time**, so a future date does not delay publication. Used for display, blog URL date segment, date filter (`/2010`, `/2010-05`, `/2010-05-02`) and sort |
| `date_end_expiry` | Nullable; `''` becomes `NULL`. **Confirmed: never used to hide anything.** Its only uses are `_format_dates()` (adds `date_end_expiry` and `date_expiry_RFC850` template variables) and `<meta http-equiv="expires">` in `inc_header*.php`. Live: all 8 rows `NULL` |
| `date_updated` | `timestamp ON UPDATE CURRENT_TIMESTAMP`; bumped by any UPDATE of the row, including bulk publish/hide and sort. Public `date_updated` = newest of the row and its custom-field `date_updated` values (title edits are not counted) |

Time zones: the edit form shows dates converted to the user's zone but saves the posted text unchanged, so a user whose zone differs from the server zone can shift the date on every save [inferred]. The public side converts a date-only value to the site zone, which is consistent with the live one-day shift (`date_created` 2010-04-24 rendered as `dcterms.issued` 2010-04-23). Rebuild: store a real UTC timestamp.

### 2.3 Create / edit flow (`Content::edit()`, `_process_edit()`) [code]
1. Rules: `type_id` required natural; `user_id` required natural; `parent_id` required natural; `title` required; `sort_order` natural; plus one rule per custom field (see `04-custom-fields.md` 3.3).
2. Order: `update_content()` (insert/update `c_content`; refreshes denormalised `type_uri_name`), then `update_title()` (insert/update the `c_titles` row for the edit language, regenerating the slug), then `update_metadata()`.
3. Success: flash message and redirect to `cms/content/edit/id/{id}/lang/{iso}`.
4. Creating a translation = open `cms/content/edit/id/{id}/lang/{new}` and save; this inserts a new `c_titles` row. It does not copy anything; structure (parent, publish, sort, dates, type) stays shared.
5. The form also contains a `meta_lang` language dropdown and a hidden `title_id`. If a user changes the dropdown and saves, the existing `title_id` is posted, so `update_title()` UPDATEs that row with the new language instead of adding a translation (same for metadata `meta_id`s) [inferred from code, untested]. The sidebar "edit by language" links are the safe route.
6. The type can be changed on an existing item; custom-field values for fields no longer assigned stay as orphans.
7. Author (`user_id`) is a dropdown of all users and is not defaulted to the current user [inferred].

### 2.4 Revisions
**None.** Saves overwrite `c_content`, `c_titles` and `c_metadata` in place; there is no history table, autosave, audit log, undo or draft copy. `date_updated` is the only trace.

### 2.5 Deletion (`delete_content()`, `delete_batch()`) [code]
- **Hard delete**, in this order: all `c_titles` rows (every language), all `c_metadata` rows, all `r_attachments` rows, then the `c_content` row. No trash, no soft delete, no per-language delete.
- MyISAM and no transaction: a failure part-way leaves partial data.
- **Children are not deleted or re-parented.** Their `parent_id` then points at a missing row. When a URL is built for such a child, `generate_uri()` cannot find the parent and never leaves its loop (1.5), so an orphaned child can hang requests that render a link to it [inferred].
- `s_site_prefs.home_content_id` is not cleared; `_home()` falls back to the auto home.
- Attached media files and `c_media` rows are kept; only the links go.
- Bulk delete is POST-only with a confirmation step (a JS `confirm()` sets the hidden `confirm` field). No CSRF token.

---


## 3. Public routing & the parser (`controllers/parser.php`)

### 3.1 Entry points
- `.htaccess` sends every non-file, non-directory request to `index.php/$1`. `config.php`: `uri_protocol = REQUEST_URI`, `index_page = index.php`. Generated links keep `index.php` (e.g. `https://legacy.lndo.site/index.php/development`) while bare URLs also work [live].
- `routes.php`: `default_controller = parser`; `search...`, `feed...`, `image...`, `filetree...`, `cms...` go to their own controllers; **everything else `(.*)` goes to `parser/index/$1`**. A page with the slug `search`, `feed`, `image`, `filetree`, `test` or `cms` is shadowed by that controller [code, route regexes; not tested].
- CI's `permitted_uri_chars` (`a-z 0-9~%.:_\-+` and space) rejects other characters before the parser runs.
- `Parser::__construct` loads `Content_model`, `File_model`, `User_model`, the `url` and `image` helpers and the pagination library, and passes `File_model` mime tables (`mime_types`, `image_types`, `playable_types`) to views. `MY_Controller::__construct` runs `_db_test()` (every table in `config/installer.php` must exist) and copies site prefs (`home_content_id`, `img_size_th/sm/md/lg`, `img_path_orig`) into view data.

### 3.2 `_parse_uri()`: classifying segments
Each segment is tested in this order; each parameter can be filled only once:

| Param | Pattern | Rule |
|---|---|---|
| `lang` | `^[a-z]{3}$` | Accepted **only if `lang_load()` finds the code in `ISO_639_LANG`** (activated or not); otherwise it stays a slug |
| `date` | `YYYY`, `YYYY-MM`, `YYYY-MM-DD` | Sets `Content_model->date_filter` (`LIKE 'value%'` on `date_created`) |
| `page` | `^p[0-9]+$` | Accepted **only as the last segment** |
| `media` | `^view$` | Everything from `view` on becomes the media URI (`/view/a/b.jpg` gives `file_uri = /a/b.jpg`) |

Remaining segments are the slug path. Pitfalls [inferred from the patterns]: a page whose slug is three lowercase letters and a known language code can never be reached; a slug like `2010` reads as a date; a slug `p2` in last position reads as page 2.

The parser then sets the language on `Site_model` and `Content_model` (default = site default language), loads CMS labels from `language/{CI_Name}/cms_lang.php` (English fallback) and site metadata (3.4), stores the page number, and for `view` runs `File_model::find_media_by_uri(TRUE)` (published media only).

**Language is chosen by URL only**: no cookie, session, `Accept-Language` or hostname. The default language is the URL with no prefix. A language with no `language/` folder gives a 500 [live, `/deu`].

### 3.3 `Parser::index()` dispatch by segment count

| Segments | Behaviour |
|---|---|
| **0** | `_home()` (1.6) |
| **1** | `find_by_uri()` on the slug, language `L`, **any parent** (`temp_id` is empty so no `parent_id` filter), `publish = 1`, first row wins. Found: breadcrumb `Home : {title}`, metadata, `_prepare_view()`. Not found: 404 |
| **2+** | `_find_content()`: each segment runs `find_by_uri()` **independently with no parent constraint**. All must resolve (`result_count == segment_count`). The last is the page; earlier ones become `$parents` (reversed, so `$parents[0]` is the immediate parent) and breadcrumb links. Any miss: 404 with a "possible matches" list |

Consequences [live]: `/development/installation`, `/features/file-structure`, `/resources/file-structure` all return 200. The canonical URL is never enforced, no redirect is issued, and same-slug pages under different parents cannot be told apart.

### 3.4 `_prepare_view()`: template data (`parser.php` 423-688)
1. `load_type()` sets the template `themes/{theme}/{type_uri_name}`.
2. With a session, `$userdata` is passed (masthead "Logged in as").
3. `$content['author']` = {name_first, name_last, username, **email**} from `c_content.user_id`; the author's e-mail reaches every template.
4. For a media request the template becomes `themes/{theme}/media` and `$media` is built (3.5).
5. `$content` base keys: `content_id`, `parent_id`, `type_id`, `type_uri_name`, `title`, `subtitle` (if non-empty), `keywords` + `keyword_links` (links to `search/k/{keyword}`), `syndication_rss` / `syndication_atom` (only when `is_index = 1`), dates from `_format_dates()` (`date_created`, `date_created_W3C`, `date_created_long`, `date_created_short`, `date_created_mmm_yyyy`, `date_created_parts`, and if set `date_end_expiry`, `date_expiry_RFC850`), `date_updated`, `date_updated_W3C`, `lang_ISO_639_3`. There is no `uri` key; use `$resource_uri`.
6. Custom fields: each `c_metadata` row becomes `$content[field_ref_name] = raw value`; a `directory` field also adds `$content['dir_listing']` and `$content['subdirs']`; labels go to `$field_labels`. A field named like a base key overwrites it (see `04-custom-fields.md` section 5).
7. `attachments`: media linked via `r_attachments`, keyed by `file_uri`, with title, mime category, extension, filename, server path and size.
8. `menu` (siblings, recursive, `sort_order` then title) and `menu_title` (1.3).
9. `children`: direct children, newest first, `limit_posts` per page, each with author, dates, attachments and its custom fields flattened onto the row; plus `total_children`, `page`, `limit`, `pages` (assumes `limit_posts > 0`).
10. `recent` (first page of children), `other_langs` (links to other translations, any publish state), `top_menu` (unused by themes).
11. Back in `index()`: `resource_uri`, `parent_uri`, `parent_title`, `breadcrumb_links`, `html_header` (theme `inc_header` or `inc_header_media` rendered to a string), `mime_icons`; then the template renders.

Cost: per-row queries (N+1). `generate_uri()` runs several queries per ancestor level per item, so a page with 10 children issues dozens. Eager-load in the rebuild.

### 3.5 Blog index pagination and gallery rendering
**Blog index (`blog`):** `children` = direct children (any type, **published only**) by date descending. The page number comes from `/p{n}` (page 1 has no suffix). The theme builds links with `MY_Pagination::create_links_proper()`: `base_url = site_url($resource_uri)`, `page_prefix = 'p'`, previous/next text only (no numbers), and nothing when there is one page. A page beyond the last returns 200 with an empty list [live, `/development/p2`]. Date URLs (`blog/2010`, `blog/2010-05`) set `date_filter` on the children query [code; no blog data to test].

**Home `recent`:** same pagination at `/p{n}` with `base_url = site_url('')`, filtered by `omit_types_home`.

**Gallery:** the template merges `attachments` and `$content['dir_listing']`. Local files link to `{resource_uri}/view{file_uri}`; external media link straight out. Thumbnails come from `view_image($path, img_size_th)`, which resizes into `MEDIA_PATH_CACHE` on demand. `subdirs` is dumped with `print_r` inside `<pre>` in the `clean` theme (unfinished feature).

**Media view (`/{page}/view/{file}`):** `find_media_by_uri(TRUE)` looks the file up by exact `c_media.file_uri` and `publish = 1`. `media.php` shows previous / index / next across the merged file list, an `<img>` at `img_size_lg`, `media_player_object()` for audio/video, `external_player()` for YouTube/Vimeo (regex `^http://...` so https links are not recognised), description, credit, keyword links and a download link with formatted size. There is **no check that the media belongs to the page in the URL**, and `filesize()` runs on the stored path.

### 3.6 Failure modes and the `/fra` hang
- **404:** status header 404 plus the theme `error_404` view with a message, "possible matches" and a home link [live].
- **Language 500:** code in `ISO_639_LANG` but no `language/` folder [live, `/deu`].
- **Runaway request (`/fra`):** `fra` is accepted by `lang_load()` and `language/francais/` exists, yet the request ends with `Maximum execution time of 91 seconds exceeded in system/database/DB_driver.php:1236` [live, Apache log]. The only unbounded loop on this path is `generate_uri()`'s `do...while ($parent > 0)` (`content_model.php` 875-889): when the parent row has no title in the language, the query returns nothing and `$parent` never changes. The exact call site was **not isolated** [inferred]. A language that is valid but has no translations must be a clean 404 or a fallback in the rebuild.
- **No fallback language:** missing translation = 404 for a page, or empty field values (`04-custom-fields.md` section 7 item 10).

### 3.7 Feeds (`controllers/feed.php`, `views/feeds/{rss,atom}.php`)
- URL `feed/{rss|atom}/{lang}[/id/{content_id}][/{date}]` (default `rss`; default language from the site).
- Without `id`: channel = site title, site `description` and `copyright`, editor and webmaster from `site_editor_id` / `site_admin_id`. With `id`: channel = that content (title, description, copyright, optional `image-poster` field as image), items = its direct children.
- Items: `list_content(TRUE)` with `omit_types_rss` removed, `limit_posts`, newest first; each has title, absolute URI from `generate_uri()`, the site editor as author, RFC 822 (RSS) or ATOM dates, all custom field values, the first attachment as RSS `<enclosure>` (Atom: all). RSS description falls back from `description` to `excerpt` to a 100-character excerpt of stripped `body`; Atom adds `summary` and full-body `content type="html"`.
- Absolute URLs for enclosures and images are built as `'http://'.$_SERVER['HTTP_HOST']`: hard-coded `http`.
- **Live:** site-wide feeds are valid but empty because only `blog_entry` has `index_rss = 1` and none exist. Unpublished content is excluded; expired content is not.

### 3.8 Site search (`controllers/search.php`)
- `POST search` (`search-text` from the masthead form) and `search/k/{keyword}` for keyword links, both rendered with `themes/{theme}/search_results`.
- `MY_Model::search()`: (1) `MATCH(value) AGAINST ('{term}')` on `c_metadata` (MyISAM FULLTEXT, scope `content`); (2) `LIKE '%term%'` on `c_titles` title / subtitle / keywords; scores are added per content id and sorted. **No publish filter, no language filter, no pagination.** The term goes through `xss_clean` and is then concatenated into SQL, which is not SQL escaping: SQL injection.
- Keyword search: `keywords REGEXP '[[:<:]]term[[:>:]]'` (MySQL 5.x word boundaries only; fails on MySQL 8) over content, and over media titles via `File_model`.
- **Both public search paths return 500 in this environment**: the raw SQL uses bare table names (`c_metadata`, `c_titles`) and `config/database.php` has no `swap_pre`, so the `phsite_` prefix is never added [live]. This corrects `02-database.md` section 6 item 14.
- Results are `generate_uri()` links for content and `image/{file_uri}` links for media.

---


## 4. Theme & template resolution

### 4.1 How a theme is selected
- **One active theme per site**: `s_site_prefs.theme` (live: `clean`), loaded by `Site_model::load_site()` for `config['site_id']` (`config/phsite_prefs.php`, value 1). No per-page, per-type, per-language or per-user theme, and no preview.
- Installed themes = sub-folders of `views/themes/` containing `_theme_info/{CI_Name}.txt` (`Site_model::list_themes()`). The admin picks one in Setup > Site preferences (`theme`, rule `required|alpha_dash`).
- `_theme_info/{english|francais}.txt` holds tab-separated `key: value` lines (`title`, `description`, `author`, `email`, `website`, `version`, `release_date`) plus a screenshot jpg. `load_theme_info()` parses it on every `Site_model` construction and **raises a PHP warning if the file for the current language is missing**.
- `$theme_path` = `BASE_PATH . '/system/application/views/themes/{theme}/'`: theme CSS is served **directly out of `system/`**, so application code must be web-readable (security issue; publish theme assets to `public/` in the rebuild).
- `DEV_MODE` is `FALSE` (`config/constants.php`). `home.php` links `clean-min.css` when it is off, but `inc_header.php` has that line commented out and always uses `clean.css` [code], so pages of one theme can load different stylesheets.

### 4.2 File resolution contract

| Need | File | Chosen by |
|---|---|---|
| Content page | `themes/{theme}/{type_uri_name}.php` | `s_types.type_uri_name`; fallback `views/display.php` |
| Home (auto) | `home.php` | zero segments and `home_content_id` is 0 or missing |
| Media viewer | `media.php` + header `inc_header_media.php` | `/view/...` in the URL |
| Search | `search_results.php` | `search` controller |
| 404 | `error_404.php` | parser failure |
| Page `<head>` | `inc_header.php`, rendered by the parser into `$html_header`. **`home.php` and `search_results.php` write their own head** | parser |
| Chrome | `masthead.php`, `inc_footer.php`, `inc_attachments.php` | `require_once('...')` relative to the theme folder |

`require_once` means a partial renders only once per request.

`clean` vs `simple_em`: same file set except that `simple_em` has no `inc_footer.php` or `inc_attachments.php` (inlined in each template); different skeleton (`#page` / `.page-wrap` vs `.wrap` / `#container`) and hard-coded script paths (`/assets/js/jquery-1.3.1.min.js`). Only `static_page.php` was compared line by line.

### 4.3 Variables injected into views

All values are merged into `$this->data` and `extract()`ed by `load->view()`, so they are plain PHP variables.

| Variable | Set by | Content |
|---|---|---|
| `$site` | `MY_Controller::_load_site_metadata()` | `lang`, `title`, `subtitle`, `keywords`, `created`, `created_W3C`, `updated`, `updated_W3C`, `syndication_rss`, `syndication_atom`, plus each **site custom field** by `field_ref_name` (`description`, `copyright`, ...). `copyright` is pre-formatted HTML: `&#169; {created year}-{updated year} {value}`; also `copyright_xml` |
| `$cms_labels` | `_load_cms_labels()` | The `cms_lang.php` table for the active language, also used for the public UI (`home`, `search`, `read_more`, `posted_by`, `keywords`, `recent_content`, `menu`, `first`, `last`, ...) |
| `$theme_path`, `$home_content_id`, `$img_size_th/sm/md/lg`, `$img_path_orig` | `MY_Controller` | Paths and site prefs |
| `$content` | `_prepare_view()` | Array in 3.4 (title, subtitle, dates, `keyword_links`, `author`, all custom fields, `dir_listing`, `subdirs`, `syndication_*`) |
| `$field_labels` | `_prepare_view()` | `{field_ref_name: label}` (unused by `clean`) |
| `$attachments` | `_attachment_info()` | `{file_uri: row}` with `title`, `subtitle`, `keywords`, `external`, `mime_type`, `mime_cat`, `extension`, `filename`, `publish`, `path_basename`, `server_path`, `server_directory`, `filesize_bytes`, `filesize_formatted`, plus media custom fields |
| `$menu`, `$menu_title` | `_prepare_view()` | Sibling tree (nodes: `content_id`, `title`, `uri`, `show_in_nav`, `menu_children`, `children`, ...) |
| `$children`, `$total_children`, `$page`, `$limit`, `$pages`, `$recent`, `$recent_total` | `_prepare_view()` / `_home()` | List data; each entry has base columns, `title`, `subtitle`, `uri`, `author`, formatted dates, `keyword_links`, `attachments`, custom fields, `parent_title`, `parent_uri` |
| `$parents` | `_find_content()` | Ancestors nearest first, each with `uri` |
| `$breadcrumb_links` | parser | Ready-made `<a>` strings plus a final plain string |
| `$resource_uri`, `$parent_uri`, `$parent_title` | parser | Current path |
| `$other_langs` | `get_other_lang_ids()` | Per other language: `lang_Native_Name`, `lang_Ref_Name`, `uri` |
| `$site_other_langs` | `_home()` | Pre-built `<a>` list; **unused** by `clean` |
| `$media` | `_prepare_view()` | `/view` pages: ids, `file_uri`, `filename`, `external`, `mime_type`, `mime_cat`, `title`, `subtitle`, `keyword_links`, `rel_path`, `server_path`, `size_bytes`, `size_formatted`, dates, media custom fields |
| `$userdata` | parser | Session array when logged in |
| `$mime_types`, `$image_types`, `$playable_types`, `$mime_icons`, `$mime_labels` | parser | Lookup tables |
| `$html_header` | parser | Rendered `inc_header` |
| `$header`, `$message` | parser | `error_404` text |
| `$term`, `$content_results`, `$media_results` | search | Search page |
| `$top_menu` | parser / search | Set but **never read** by any theme |


### 4.4 Legacy helpers and framework calls themes depend on

| Dependency | Used for | Rebuild equivalent |
|---|---|---|
| `anchor($uri, $text, $attrs)` (URL helper, 31 uses) | every link; builds `site_url()` links | `route()` / `url()` |
| `site_url()` | pagination base, search form action | `url()` |
| `build_menu($tree, $levels, $skip_id, $level)` (`phsite_helper`) | sidebar and home menus | Blade component `<x-nav-tree :items :depth :skip>` |
| `ul($array)` (HTML helper) | search results, language lists | Blade loop |
| `view_image($path, $size, $attrs, $square, $link_only)` (`image_helper`) | thumbnails, media view | Image service (Intervention / Glide) with cached derivatives; legacy writes to `MEDIA_PATH_CACHE` |
| `media_player_object()`, `is_video_link()`, `external_player()` (`image_helper`) | media view | Blade components (`<video>`, `<audio>`, oEmbed). `is_video_link` only matches `http://` YouTube/Vimeo |
| `convert_time($time, $zone, $format)` (`timezone_helper`) | all dates | Carbon `->setTimezone()->format()` |
| `$this->pagination->initialize()` / `create_links_proper()` | `blog.php`, `home.php` | `LengthAwarePaginator` with a `p{n}` path segment |
| `$this->lang->load('mime', ...)` / `->line('mime')` | `gallery.php` | `__()` / lang files |
| `$this->Site_model->img_size_*`, `$this->Content_model->lang_CI_Name` | several templates | Pass as plain view data |
| Constants `BASE_PATH`, `ROOT_REL`, `MEDIA_PATH_ORIG`, `DEV_MODE` | headers, gallery, attachments | `config()`, `Storage` disk |

Templates are PHP with HTML built in `echo` strings (XHTML 1.0 Strict) and trust their data: `echo $content['body']` prints stored HTML, and titles, subtitles, keywords and descriptions are echoed **unescaped**, including inside `<meta content="...">`. A title containing a quote breaks the tag; markup in a title is injected (stored XSS). `$child['body']` and `$child['excerpt']` are printed raw in lists.

### 4.5 Template behaviour per file (what the Blade views must reproduce)
- **`static_page`**: `h1` title, `h2` subtitle, raw `body`; sidebar: attachments partial, then `h4 {menu_title}` + `build_menu($menu, 2, $skip)` where `$skip = content_id` only if `parent_id > 0`.
- **`blog`**: `h1`, `description`; per child: `h3` linked title, `h4` subtitle, byline (`posted_by`: date + author), `excerpt` with "read more", else raw `body`, keyword links; pagination; sidebar `recent` + sibling menu. Note it tests `$subtitle`, an undefined variable (the value is `$content['subtitle']`), so the blog subtitle never shows [code].
- **`blog_entry`**: previous / index (`$parents[0]`) / next from `$menu` order, `h1`, `h2`, byline, raw `body`, keyword links; same sidebar as `blog`.
- **`gallery`**: `<style>` computed from `img_size_th`; `h1`, `description`; thumbnail list (3.5).
- **`home`**: own `<head>` (title = site title, Dublin Core meta); `recent` articles (title link, byline with parent link, `image_poster` attachment matched on `media_id`, `excerpt` or raw `body`, keywords); pagination; sidebar "about this site" (`$site['description']`) and the full `menu` at depth 2.
- **`media`**: see 3.5.
- **`inc_header`**: `<title>` = `{content title}[ | {site title}]` (the site title is omitted for the home content), `dc.title`, `dc.description` / `Description` (field `description`), `Keywords` (page, else site), `dcterms.issued` / `modified`, `expires`, `dc.creator` ("Last, First"), RSS/Atom `<link rel=alternate>` for the page (index types) and for the site.
- **`masthead`**: site title link, subtitle, search form (`POST search`, field `search-text`), logged-in links, breadcrumb (` : ` separated) and an "other languages" list.
- **Field names the templates expect:** `body`, `description`, `excerpt`, `image_poster`, `creator` (media). The feed code looks for **`image-poster`** (hyphen), while `home.php` uses `image_poster` (underscore), so a field named for one never works for the other [code]. These fields are created by the admin in Setup > Fields; only `body` and `description` exist live.

---


## 5. Suggested Laravel architecture

Builds on `02-database.md` section 7 and `04-custom-fields.md` section 8. Names are suggestions.

### 5.1 Design decisions (fixing the legacy problems)

| Legacy behaviour | Decision |
|---|---|
| Type behaviour hidden in a template file name and 5 flags | `content_types` table with explicit `template`, `is_index`, `children_in_menu`, `show_on_home`, `in_feed` (positive logic, no inverted flags); one Blade view per type |
| URL rebuilt by walking parents per request; slug regenerated on every save | Store a **materialised `path` per translation** (unique per locale), recomputed in a queued job when a slug or ancestor changes; keep old paths in `content_redirects` |
| Parser accepts any parent chain | Resolve the **whole path** with one lookup (`WHERE locale = ? AND path = ?`); 404 otherwise; 301 to canonical |
| Language prefix only when 2+ translations exist | **Fixed rule**: default locale has no prefix, every other locale has `/{locale}` (configurable) |
| 3-letter ISO 639-3 in URLs | Keep ISO 639-3 as the stored `locale`; map to the URL segment once (`eng` -> none, `fra` -> `fr` or `fra`) |
| `publish` only; expiry and future date ignored | `status` + `published_at` + `expires_at`; **one `published()` scope applied everywhere** (home, parents, attachments, search, feeds, language switcher) |
| No revisions, hard delete, orphaned children | Soft deletes, `content_revisions` (JSON snapshot per save), block delete or re-parent children |
| Status/dates shared across translations | Keep structure on `contents`; decide with the owner whether status and dates must be per translation (the legacy cannot do that) |
| N+1 queries, `eval()` sorting | Eager loading, `orderBy('position')`, recursive CTE or nested set |
| Search broken and injectable | Scout/Meilisearch, or FULLTEXT/`LIKE` with bindings, filtered by locale and `published()`, paginated |
| Raw echo of titles and bodies | Blade `{{ }}`; sanitise rich text on save (HTMLPurifier) and print only that field with `{!! !!}` |

### 5.2 Schema

```php
Schema::create('content_types', function (Blueprint $t) {
    $t->id();
    $t->string('handle', 50)->unique();          // static_page, blog_entry, blog, gallery
    $t->json('label');                           // {"en":"Page","fr":"Page"}
    $t->string('template', 100);                 // e.g. 'content.static_page'
    $t->boolean('is_index')->default(false);     // lists children, may add date segments
    $t->foreignId('parent_type_id')->nullable()->constrained('content_types')->nullOnDelete();
    $t->boolean('show_on_home')->default(true);  // was index_home (inverted)
    $t->boolean('in_feed')->default(true);       // was index_rss (inverted)
    $t->boolean('children_in_menu')->default(true); // was menu_children
    $t->timestamps();
});

Schema::create('contents', function (Blueprint $t) {
    $t->id();
    $t->foreignId('content_type_id')->constrained();
    $t->foreignId('parent_id')->nullable()->constrained('contents')->nullOnDelete();
    $t->foreignId('user_id')->constrained();      // author
    $t->unsignedInteger('position')->default(0); // was sort_order
    $t->boolean('show_in_nav')->default(true);
    $t->string('status', 20)->default('draft');  // draft | published
    $t->dateTime('published_at')->nullable();    // was date_created, a real UTC timestamp
    $t->dateTime('expires_at')->nullable();      // was date_end_expiry, now enforced
    $t->timestamps();
    $t->softDeletes();
    $t->index(['parent_id', 'position']);
});
```


```php
Schema::create('content_translations', function (Blueprint $t) {
    $t->id();
    $t->foreignId('content_id')->constrained()->cascadeOnDelete();
    $t->string('locale', 8);
    $t->string('title');
    $t->string('subtitle')->nullable();
    $t->string('slug');                          // was c_titles.uri_title
    $t->string('path', 700);                     // materialised, e.g. 'development/file-structure'
    $t->text('keywords_legacy')->nullable();     // until tags are migrated
    $t->timestamps();
    $t->unique(['content_id', 'locale']);
    $t->unique(['locale', 'path']);
});

Schema::create('content_redirects', function (Blueprint $t) {
    $t->id();
    $t->string('locale', 8);
    $t->string('from_path', 700);
    $t->foreignId('content_id')->constrained()->cascadeOnDelete();
    $t->unique(['locale', 'from_path']);
});

Schema::create('content_revisions', function (Blueprint $t) {
    $t->id();
    $t->foreignId('content_id')->constrained()->cascadeOnDelete();
    $t->string('locale', 8)->nullable();
    $t->foreignId('user_id')->nullable()->constrained();
    $t->json('snapshot');                        // translation + field values + structure
    $t->timestamps();
});

Schema::create('content_media', function (Blueprint $t) {   // was r_attachments
    $t->foreignId('content_id')->constrained()->cascadeOnDelete();
    $t->foreignId('media_id')->constrained('media')->cascadeOnDelete();
    $t->unsignedInteger('position')->default(0);
    $t->unique(['content_id', 'media_id']);
});
```
`site_settings` (was `s_site_prefs`): add `home_content_id` (nullable FK), `theme`, `default_locale`, `timezone`, `per_page`; drop `home_content_type` (unused publicly). Custom field values use `field_values` from `04-custom-fields.md` (`fieldable_type = content`).

**Slug rules:** `Str::slug($title, '-', $locale)` (transliterates non-Latin scripts, fixing the empty-slug case); on a sibling collision append `-2`; changing a slug or a parent updates `path` for the item and all descendants in one transaction and writes `content_redirects`.

**Data migration (`c_content` + `c_titles` -> new tables):**
- `date_created` (date) -> `published_at` at 00:00 **site timezone**, stored as UTC; `date_end_expiry` stays null.
- `publish` -> `status`; `sort_order` NULL -> 0.
- Build `path` by walking `parent_id` once per locale in PHP using each translation's `uri_title`. **Detect parents with no title in that locale** (the condition that hangs `generate_uri()`) and report them instead of failing.
- If a type has `is_index = 1`, decide whether to keep the `YYYY-MM-DD` URL segment; if yes make it part of `path` explicitly.
- Migrate only `c_titles.scope = 'content'` here; the one `site` row goes to site settings.
- Live volume is tiny (8 content rows, 9 title rows, 1 language).


### 5.3 Slug routing

Register the catch-all **last** in `routes/web.php`, after `/cms`, `/search`, `/feed`, `/media`; reserve those words so a page slug can never collide with them (validate on save).

```php
// routes/web.php (order matters)
Route::get('/search', SearchController::class)->name('search');
Route::get('/feed/{format}/{locale?}/{content?}', FeedController::class)->whereIn('format', ['rss', 'atom']);
Route::get('/{locale}/{path?}', PublicContentController::class)
    ->where('locale', config('site.locale_pattern'))        // e.g. 'fr|de', non-default locales only
    ->where('path', '.*');
Route::get('/{path?}', PublicContentController::class)->where('path', '.*')->defaults('locale', null);
```

```php
class PublicContentController extends Controller
{
    public function __invoke(Request $r, ?string $locale = null, string $path = '')
    {
        $locale ??= config('site.default_locale');
        app()->setLocale($locale);

        // legacy suffixes: /p2, /view/{media}, and date filters on index types
        [$path, $page, $mediaPath, $date] = PathParser::split($path);   // /p{n} only as last segment

        if ($path === '') {
            $content = Site::current()->homeContent ?? null;             // published() applied
            return $content ? $this->render($content, $locale, $page) : $this->autoHome($locale, $page);
        }

        $translation = ContentTranslation::query()
            ->where('locale', $locale)->where('path', $path)
            ->whereHas('content', fn ($q) => $q->published())
            ->with(['content.type', 'content.fieldValues.field', 'content.media'])
            ->first();

        if (! $translation) {
            $redirect = ContentRedirect::where(['locale' => $locale, 'from_path' => $path])->first();
            abort_if(! $redirect, 404);
            return redirect($redirect->content->urlFor($locale), 301);
        }

        return $mediaPath
            ? $this->renderMedia($translation->content, $mediaPath, $locale)
            : $this->render($translation->content, $locale, $page);
    }
}
```
Rules to preserve or fix:
- **Segment classification**: `/p{n}` (last segment only) = page number; `/view/...` = media; `YYYY[-MM[-DD]]` under an index type = date filter. Keep these as an explicit `PathParser` with tests, and forbid page slugs that match `^p\d+$`, `^\d{4}(-\d{2}){0,2}$`, `view` or a locale code.
- **Missing translation:** 404, or (new option) render the default-language version with `rel="alternate"` and a language notice.
- **Preview:** admins (`auth` + policy) may view drafts via `?preview=token`; legacy has no preview.
- **Canonical URLs:** 301 to the canonical path; set `<link rel="canonical">` and `hreflang` for each translation (replaces the `other_langs` list).
- **Legacy URL compatibility:** the old public URL is the slug path (`/development/file-structure`); keep it as `path`. Add a one-time redirect for URLs that only worked because of the missing parent check (e.g. `/file-structure`) if analytics show they are used.
- **Language prefix:** a language that is configured but has no translation of the requested page returns 404 (legacy: 500 or hang).

### 5.4 Nested pages and menus

```php
class Content extends Model
{
    use SoftDeletes, HasCustomFields;

    public function scopePublished($q) {
        return $q->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
    public function parent()   { return $this->belongsTo(self::class, 'parent_id'); }
    public function children() { return $this->hasMany(self::class, 'parent_id')->orderBy('position'); }
    public function type()     { return $this->belongsTo(ContentType::class, 'content_type_id'); }
    public function translations() { return $this->hasMany(ContentTranslation::class); }
    public function media()    { return $this->belongsToMany(Media::class, 'content_media')->withPivot('position')->orderBy('position'); }
}
```
- **Menu builder** (replaces `build_menu` + `get_descendant_content`): one query for all published, `show_in_nav` rows of the locale (`contents` join `content_translations`), grouped by `parent_id` in PHP into a tree, cached per locale with a tag flushed on content save. Expose a `NavTree` service with `forContent(Content $c)` (siblings, skip self when `parent_id` is set, depth 2, children only when `type.children_in_menu`) and `top(locale)` (root items, which the legacy computed but never rendered).
- **Breadcrumbs:** ancestors from the materialised path; each ancestor is only linked if published.
- **Prev / next in a blog:** by `published_at` within the same parent (legacy used menu order, not date order, which is probably not what authors expect; confirm).
- **Home page:** `site_settings.home_content_id`; when set, the home page is removed from the menu (what the legacy code intended but did not do); when null, an auto home lists `published()` content of types with `show_on_home`, paginated.
- **Reorder UI:** drag-and-drop writes `position` for all siblings in one request (fixes the broken legacy sort form).


### 5.5 Blade / Inertia view data

Replace the ~40 loose template variables with **one typed view model** per page, built by the controller (`PageData` or an API Resource). Escape by default; only sanitised rich text is printed raw.

```php
// App\Http\Resources\PageResource (same shape for Blade and Inertia props)
[
  'site'        => ['title','subtitle','locale','description','copyright','feeds'=>['rss','atom'],'locales'=>[['code','label','url']]],
  'page'        => [
      'id','type'=>'static_page|blog_entry|blog|gallery','title','subtitle','url','canonical',
      'published_at','updated_at','expires_at','author'=>['name'],   // no e-mail unless needed
      'keywords'=>[['label','url']],
      'fields'   => ['body'=>'<sanitised html>','description'=>'...','excerpt'=>'...'],  // namespaced
      'attachments'=>[['id','title','url','mime','size','thumb']],
  ],
  'breadcrumbs' => [['title','url']],
  'menu'        => ['title'=>'...','items'=>[['title','url','children'=>[...]]]],
  'children'    => LengthAwarePaginator<PageCard>,   // blog / gallery / home lists
  'alternates'  => [['locale','url']],               // hreflang + language switcher
  'seo'         => ['title','description','keywords','og'=>[...]],
]
```

| Legacy variable | New location |
|---|---|
| `$site`, `$cms_labels` | `site` prop + `lang/{locale}/ui.php` (`__('ui.read_more')`) |
| `$content[...]` (flat, includes custom fields) | `page` + `page.fields.*` (no name collisions) |
| `$menu`, `$menu_title`, `$top_menu` | `menu` (+ optional `topMenu`) |
| `$children`, `$total_children`, `$page`, `$limit`, `$pages` | `children` paginator (`->items()`, `->currentPage()`, `->links()`) |
| `$recent` | `recent` (short list), index and entry pages only |
| `$parents`, `$breadcrumb_links` | `breadcrumbs` |
| `$other_langs`, `$site_other_langs` | `alternates` |
| `$attachments`, `dir_listing`, `subdirs` | `page.attachments` and a gallery list from `Storage::disk('media')->files($dir)` |
| `$media` | `media` prop on the media route |
| `$html_header` | `<x-seo :seo="$seo">` or Inertia `<Head>` |
| `$userdata` | `auth()->user()` / shared Inertia prop |

Blade layout: `layouts/app.blade.php` (head, masthead, footer) and `content/{handle}.blade.php` per type, resolved from `content_types.template` with a `content.default` fallback. A theme = a folder of views plus `public/themes/{theme}`, selected with `View::addNamespace('theme', resource_path("themes/{$theme}"))`. Components: `<x-nav-tree>`, `<x-pagination-prevnext>`, `<x-attachments>`, `<x-thumb>`, `<x-breadcrumbs>`. With Inertia use `Inertia::render("Public/{$type}", $props)` with the same props; enable SSR for SEO parity with the server-rendered legacy pages.

Dates: use Carbon `translatedFormat` in the site timezone and locale instead of the `order_date_*` token arrays in `calendar_lang.php`.

### 5.6 Feeds and search
- **Feeds:** `/feed/{rss|atom}/{locale}/{content?}` built from `published()` items of types with `in_feed`, newest first (`spatie/laravel-feed` or Blade XML views); absolute URLs from `url()` so https is respected; `<enclosure>` for the first attachment (RSS); agree one handle for the feed image field (legacy mixes `image-poster` and `image_poster`).
- **Search:** `GET /search?q=` (not POST), scoped by locale and `published()`, paginated, over title, subtitle, keywords and field values, with bound parameters. Keyword links become `/tag/{slug}` and need the `tags` table suggested in `02-database.md`.


### 5.7 Behaviour checklist for the rebuild (acceptance tests)
1. `/development/file-structure` resolves; `/features/file-structure` returns 404 (legacy 200).
2. Unpublished, future-dated and expired content returns 404 on every public surface: page, home, menu, parent URLs, language switcher, attachments, feeds, search.
3. A valid but untranslated locale returns 404 (or the configured fallback) and **never hangs**.
4. Renaming a slug 301-redirects the old path; changing a parent updates descendants' paths.
5. `/p2` beyond the last page: decide 404 vs empty list (legacy 200 and empty).
6. Slug collisions among siblings are resolved at save time; reserved words, `p\d+`, date-like slugs and locale codes are rejected.
7. Home page is shown at `/`, absent from the menu, and its own path either redirects to `/` or still works (decide).
8. Menu: depth 2, only `show_in_nav`, only published, children only for types with `children_in_menu`.
9. Titles and bodies containing quotes and HTML render safely.
10. Gallery and media pages: prev/next across the merged file list; media not attached to the page returns 404.

---

## 6. Open questions for the site owner
1. Should translations publish independently (status and dates per language), or stay shared as in the legacy?
2. Keep 3-letter language codes in URLs (`/fra/...`) or move to 2-letter (`/fr/...`)? Keep the "prefix only when 2+ translations exist" behaviour? (Not recommended.)
3. Is the blog date URL segment (`/blog/2010-05-02/entry`) wanted? Live data has none because `blog.is_index = 0`.
4. Who may preview drafts, and should scheduled publishing (`published_at` in the future) be a feature? The legacy form calls it "Start date" but never applies it.
5. Is the second theme (`simple_em`) still needed, or only `clean`?
6. Which legacy-only output must be reproduced: Dublin Core meta tags, `<meta http-equiv="expires">`, the "recent content" sidebar, the media viewer with prev/next?
7. Are any legacy URLs that only work through the missing parent check (e.g. `/installation`) used externally?

## 7. Not verified / limitations
- No admin write path was executed (save, sort, publish, delete, language switch). Sections 2.3 to 2.5 and the sort-screen bug (1.4) come from code reading.
- No blog, blog entry or gallery data exists live, so 3.5 and the `blog`, `blog_entry`, `gallery` and `media` templates were read, not rendered.
- The exact call site of the `/fra` runaway request was not isolated (3.6); only the 91 s timeout inside the DB driver was observed in the Apache log.
- `simple_em` was compared by file list and one file diff only.
- The `fra` and `deu` rows of `ISO_639_LANG` were not read (that query returned nothing).
- REA's browser was not used; all live data comes from `curl`, the Apache log and the `lando mysql` queries that returned.
- Line numbers for `content.php` and `MY_Model.php` match HEAD `527a744` (the files changed on 2026-11-25: language functions rewritten to Active Record, a Language column added to the content list). Line numbers cited in `04-custom-fields.md` predate that commit and have shifted.
- Observation about the working tree: the repository history shows the PHP files were modified on 2026-11-25 (commit `3d99915` "fix language functions in MY_Model use active record, proper db prefixing"). I read most of `MY_Model.php` before that point in my session; I re-checked the search, load_title and keyword functions at HEAD and they are unchanged in logic, but language functions (`list_langs`, `lang_load`, `get_lang_native_name`) now differ from the version first read.



---

## 8. URL generation and pretty permalink rewriting

Sources read: `.lando.yml`, `/.htaccess` (repo root, which is also the webroot), `system/application/config/config.php`. Not run live: no request was made for this section; the behaviour below is derived from the config files.

### 8.1 Current settings

| Setting | Value | Effect |
|---|---|---|
| `$config['index_page']` | `"index.php"` | `site_url()`, `anchor()`, `redirect()` and `base_url`-based helpers prepend `index.php/` to every generated link. |
| `$config['uri_protocol']` | `"REQUEST_URI"` | CI 1.7.3 reads the route from `$_SERVER['REQUEST_URI']` (minus the base path and a leading `index.php`). It does not need PATH_INFO. |
| `$config['url_suffix']` | `""` | No suffix such as `.html` is appended. |
| `$config['base_url']` | computed from `HTTP_HOST` and `dirname(SCRIPT_NAME)` | Scheme, host and sub-folder are detected per request, so it works on `http://legacy.lndo.site/` without edits. |
| `enable_query_strings` | `FALSE` | Segment-based URLs. |
| `permitted_uri_chars` | `a-z 0-9~%.:_\-+` | Slugs and locale codes must fit this set. |

### 8.2 Server and `.htaccess`

- `.lando.yml`: recipe `lamp`, `via: apache`, `webroot: .`, PHP 5.6, MySQL 5.7, plus a phpMyAdmin service. The server is **Apache**, not nginx, so `.htaccess` is honoured.
- `/.htaccess` exists. Besides many `AddType` lines for audio and video MIME types, inside `<IfModule mod_rewrite.c>` it has:
  1. `RewriteCond %{REQUEST_URI} ^system.*` then `RewriteRule ^(.*)$ /index.php?/$1 [L]`. This is the stock CI snippet to block direct access to `system/`. It never matches in practice because `REQUEST_URI` always begins with `/`, so it is effectively dead code. In any case `system/` is not protected by it.
  2. `RewriteCond %{REQUEST_FILENAME} !-f`, `RewriteCond %{REQUEST_FILENAME} !-d`, `RewriteRule ^(.*)$ index.php/$1 [L]`. Any request that is not a real file or directory is passed to `index.php` with the original path as PATH_INFO.
  3. If mod_rewrite is missing: `ErrorDocument 404 /index.php`.

### 8.3 Why `index.php` appears in URLs on Lando

Both routes work: `/about` is rewritten internally to `index.php/about`, so the rewriting is already active. The `index.php` that shows up is only in links the app **generates**, because `$config['index_page'] = "index.php"`. CI's `site_url()` builds `base_url + index_page + '/' + uri`, so every menu link, `anchor()` and `redirect()` emits `http://legacy.lndo.site/index.php/...`. Visiting the address without `index.php` still works thanks to rule 2, which means the site is reachable under two URLs (a duplicate-content/SEO issue; note that the slug 301 redirects in section 2 also build their target with `site_url()`).

### 8.4 What enables clean URLs in the legacy app

All of these must hold:
1. Apache with `mod_rewrite` enabled and `AllowOverride` allowing `.htaccess` (true on Lando lamp).
2. The `.htaccess` rule 2 above (already present).
3. `$config['index_page'] = "";` in `config.php` (the only change needed; the comment in the file says so).
4. `uri_protocol` can stay `REQUEST_URI` (works with the rewrite) or `AUTO`. `url_suffix` stays empty.
5. Optional hardening: change rule 1 to `RewriteCond %{REQUEST_URI} ^/(system|static/\.\.)`. Consider denying `system/` outright.

This was not applied, as the task is documentation only.

### 8.5 How Laravel handles this natively

- The webroot is `public/`, so `system/`-like code (`app/`, `config/`, `.env`) is never web-reachable. This replaces the legacy `system/` protection rule.
- `public/.htaccess` ships with Laravel and does the equivalent of rule 2: it enables `RewriteEngine On`, passes the `Authorization` and `X-XSRF-Token` headers, redirects trailing slashes to non-slash URLs for non-directories, and sends everything that is not an existing file or directory to `public/index.php` (front controller):
  ```apache
  RewriteCond %{REQUEST_FILENAME} !-d
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteRule ^ index.php [L]
  ```
  On nginx the same is done with `try_files $uri $uri/ /index.php?$query_string;`. On Lando set `webroot: public`.
- There is no `index_page` setting. URLs are generated by `url()`, `route()` and `redirect()`, which never include `index.php`. The base URL comes from `APP_URL` in `.env` (or the request).
- Routing is declared in `routes/web.php`, not inferred from controller/method names. For this CMS, the page tree and language prefix map to something like:
  ```php
  Route::prefix('{locale?}')->where(['locale' => '[a-z]{2,3}'])->group(function () {
      Route::get('/', [PageController::class, 'home'])->name('home');
      Route::get('/{path}', [PageController::class, 'show'])->where('path', '.*')->name('page');
  });
  ```
  with the catch-all route registered last, so specific routes (`/admin`, `/feed`, `/media`) win, and the controller returning 404 if no slug path matches (see sections 1 to 3 for the legacy lookup rules).
- Replacing `url_suffix` and `uri_protocol`: neither exists; suffixes are part of the route pattern, and the request URI is read by Symfony HttpFoundation.

### 8.6 Migration notes
- Decide on one canonical URL form (no `index.php`). Add 301s from legacy `/index.php/...` links in `routes/web.php` or the web server, since old links may be indexed.
- Replace every `site_url()`/`anchor()` call with `url()`/`route()` and keep slugs within the old `permitted_uri_chars`.
