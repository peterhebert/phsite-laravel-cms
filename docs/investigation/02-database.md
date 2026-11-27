# 02 – Database Architecture
> **Rebuild decisions (see `07-stack-and-decisions.md`, which wins on conflict):** no multi-site (`site_id` columns and `r_sites_users` are dropped; `s_site_prefs` becomes a single `site_settings` row); `users.role` enum (`admin`/`editor`) replaces `site_user`; 2-letter locales; custom field values stored as JSON. Section 7's mapping is superseded accordingly.

> **No data migration (see `07-stack-and-decisions.md` §9):** legacy content is discarded; any "Data migration", "Migration:", "legacy password migration" or import steps in this file are reference only. Defaults are created by Laravel seeders.



Sources cross-referenced:
- `docs/schema.sql` (phpMyAdmin dump, MySQL 5.7.43, DB `lamp`, `SQL_MODE = NO_AUTO_VALUE_ON_ZERO`; structure only, no data)
- `system/application/config/database.php` (driver `mysql`, **`dbprefix = phsite_`**, `char_set = utf8`, `dbcollat = utf8_general_ci`)
- `system/application/config/installer.php` (original CREATE TABLE and seed data)
- `system/application/libraries/MY_Model.php`, `models/{content,file,site,user}_model.php`, `controllers/cms/install.php`, `helpers/phsite_helper.php`

Table names below are written **without** the `phsite_` prefix; CodeIgniter adds it (`$this->db->get('c_titles')` -> `phsite_c_titles`).

> **Schema prefix (confirmed live):** every table in the live database carries the `phsite_` prefix (e.g. `phsite_c_titles`, `phsite_c_metadata`, `phsite_c_content`, `phsite_s_users`). In the Laravel rebuild, drop the prefix or set it deliberately via the connection `prefix` option. Live checks are recorded in `docs/02b-live-data-checks.md`.

## 1. Architecture overview

15 tables. Prefix convention: `c_` = content data, `s_` = settings/definitions, `r_` = relationship/lookup. There are **no real foreign keys** and almost no secondary indexes.

The design is an **EAV + polymorphic `scope`** model:

- `c_content` / `c_media` hold only structural data (ids, dates, flags).
- `c_titles` holds title / URI slug / subtitle / keywords **per language** for any entity, selected via `(scope, rel_id, lang_ISO_639_3)`. A translation is simply another row for the same `(scope, rel_id)`.
- `c_metadata` holds custom field values (EAV) per entity and language.
- `s_fields` defines custom fields; `r_fields` assigns fields to a scope / type; `s_lists` + `r_list_vals` provide dropdown options.
- `s_labels` provides translated labels for fields, types and lists.
- `s_types` defines content types and media types (`scope` = `content` | `media`).

### Polymorphic `scope` values (observed in code and seed data)

| Column | Values | What `rel_id` / `rf_rel_id` points to |
|---|---|---|
| `c_titles.scope` | `content`, `media` | `c_content.content_id` / `c_media.media_id` |
| `c_metadata.scope` | `content`, `media`, `users`, `site`, `types` (`MY_Model::$scope_list`) | content_id / media_id / user_id / site_id |
| `r_fields.scope` | `types`, `users`, `site` | `rf_rel_id` = `s_types.type_id` (types), site_id (site, seed uses 1), 0/empty (users) |
| `s_labels.scope` | `field`, `types`, `list` | `s_fields.field_id` / `s_types.type_id` / `s_lists.list_id` |
| `s_types.scope` | `content`, `media` | n/a |

`scope` is a `text` column: no enum, no index. `rel_id` has no index.

**Confirmed live scopes (`docs/02b-live-data-checks.md`):** only `content` and `site` are actively used.

| Table | `scope` | Rows |
|---|---|---|
| `phsite_c_titles` | `content` | 8 |
| `phsite_c_titles` | `site` | 1 |
| `phsite_c_metadata` | `content` | 16 |
| `phsite_c_metadata` | `site` | 1 |

`media`, `users` and `types` scopes have no rows in `c_titles` / `c_metadata` on the live DB. Note that `c_titles` has a live `site` scope, which the code-derived list above (`content`, `media`) did not predict. The rebuild only needs to support content and site translations/fields, though `media` support may still be wanted for the media manager feature.

## 2. Entity relationship diagram (implicit FKs)

```mermaid
erDiagram
  s_site_prefs ||--o{ c_content : "site_id"
  s_site_prefs ||--o{ c_media : "site_id"
  s_site_prefs ||--o{ r_sites_users : "site_id"
  s_users ||--o{ r_sites_users : "user_id"
  s_users ||--o{ c_content : "user_id (author)"
  s_types ||--o{ c_content : "type_id"
  s_types ||--o{ s_types : "parent_type (0 = none)"
  c_content ||--o{ c_content : "parent_id (0 = root)"
  c_content ||--o{ r_attachments : "content_id"
  c_media ||--o{ r_attachments : "media_id"
  c_content ||--o{ c_titles : "rel_id (scope=content)"
  c_media ||--o{ c_titles : "rel_id (scope=media)"
  c_content ||--o{ c_metadata : "rel_id (scope=content)"
  c_media ||--o{ c_metadata : "rel_id (scope=media)"
  s_users ||--o{ c_metadata : "rel_id (scope=users)"
  s_fields ||--o{ c_metadata : "field_id"
  s_fields ||--o{ r_fields : "field_id"
  s_types ||--o{ r_fields : "rf_rel_id (scope=types)"
  s_lists ||--o{ s_fields : "list_id (0 = none)"
  s_lists ||--o{ r_list_vals : "list_id"
  s_fields ||--o{ s_labels : "rel_id (scope=field)"
  s_types ||--o{ s_labels : "rel_id (scope=types)"
  s_lists ||--o{ s_labels : "rel_id (scope=list)"
  ISO_639_LANG ||--o{ c_titles : "lang_ISO_639_3"
  ISO_639_LANG ||--o{ c_metadata : "lang_ISO_639_3"
  ISO_639_LANG ||--o{ s_labels : "lang_ISO_639_3"
  ISO_639_LANG ||--o{ r_list_vals : "lang_ISO_639_3"
  ISO_639_LANG ||--o{ s_site_prefs : "default_lang"
```

Other implicit references: `s_site_prefs.default_content_type` / `home_content_type` -> `s_types.type_id`; `s_site_prefs.home_content_id` -> `c_content.content_id`; `s_site_prefs.site_admin_id` / `site_editor_id` -> `s_users.user_id`.

## 3. Table reference

Legend: **PK** primary key, **AI** auto_increment, **FK?** implicit (unenforced) foreign key.

### 3.1 `c_content` - content items (pages, blog entries, blogs, galleries)
MyISAM, utf8. PK `content_id`. No other indexes.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `content_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `user_id` | int(10) UNSIGNED | NOT NULL, `1` | FK? `s_users.user_id` (author) |
| `site_id` | int(10) UNSIGNED | NOT NULL, `1` | FK? `s_site_prefs.site_id`. Filtered on in reads, **never written** by `update_content()` |
| `parent_id` | int(10) **signed** | NOT NULL, `0` | FK? `c_content.content_id` (self). `0` = root (installer comment: `-1` = non-hierarchical) |
| `type_id` | int(10) UNSIGNED | NOT NULL | FK? `s_types.type_id` (scope content) |
| `type_uri_name` | text | NOT NULL | **Denormalized copy** of `s_types.type_uri_name`, set in `update_content()` via `load_type()` |
| `date_created` | **date** | NOT NULL | Code writes `date('Y-m-d H:i:s')`, so the time part is truncated (installer defined datetime) |
| `date_end_expiry` | date | NULL | `''` is coerced to `NULL` in `update_content()` |
| `date_updated` | timestamp | NULL, `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |
| `publish` | tinyint(1) | NOT NULL, no default | |
| `show_in_nav` | tinyint(1) | NOT NULL, no default | |
| `sort_order` | int(10) UNSIGNED | NULL | Installer named it `order` |

Used by `content_model`: list/load/update/delete, tree building via `parent_id`, `update_order`, `update_publish`, `update_navigation`.

### 3.2 `c_media` - media library files
MyISAM, utf8. PK `media_id`.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `media_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `site_id` | int(10) UNSIGNED | NOT NULL, `1` | FK? `s_site_prefs`. Filtered in `load_media()`, not written by `update_media()` |
| `file_uri` | text | NULL | Path relative to media root; matched by equality and by `REGEXP '^dir([^/]+)$'`; unindexed TEXT |
| `external` | tinyint(1) | NOT NULL, `0` | 1 = external file (affects delete) |
| `mime_type` | varchar(100) | NULL, `'image/jpeg'` | Prefix-matched with `LIKE 'image%'`; the category matches `s_types.type_uri_name` where scope=media |
| `date_created` | datetime | NOT NULL | |
| `publish` | tinyint(1) | NOT NULL, `1` | |

### 3.3 `c_metadata` - custom field values (EAV)
MyISAM, utf8. PK `meta_id`; FULLTEXT `value`(`value`).

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `meta_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `site_id` | int(10) UNSIGNED | NOT NULL, `1` | Never written by PHP |
| `scope` | text | NOT NULL | See scope table |
| `rel_id` | int(10) UNSIGNED | NOT NULL | Polymorphic FK by `scope` |
| `field_id` | int(10) UNSIGNED | NOT NULL | FK? `s_fields.field_id` |
| `field_ref_name` | text | NOT NULL | Denormalized `s_fields.field_ref_name` |
| `value` | text | NOT NULL | Raw value; multi-values are **pipe-delimited**; saved through `utf8_encode()` |
| `lang_ISO_639_3` | varchar(3) | NULL | `''` for language-independent fields (`field_needs_lang = 0`); reads use `lang = X OR lang = ''` |
| `date_updated` | timestamp | NOT NULL, `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

Logical unique key (not enforced): `(scope, rel_id, field_id, lang_ISO_639_3)`. A row is deleted when its value becomes empty and the field is not required.

### 3.4 `c_titles` - per-language title, slug, subtitle, keywords
MyISAM, utf8. PK `title_id`; FULLTEXT `title`(`title`,`subtitle`); FULLTEXT `keywords`(`keywords`).

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `title_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `site_id` | int(10) UNSIGNED | NOT NULL, `1` | Never written by PHP |
| `scope` | text | NOT NULL | `content` or `media` |
| `title` | text | NOT NULL | |
| `uri_title` | text | NOT NULL | URL slug from `convert_uri($title, URI_SEPARATOR)`; used for public routing (`find_by_uri`, `find_by_uri_title`); **not unique, not indexed** |
| `subtitle` | text | NULL | |
| `keywords` | text | NULL | **Comma-separated** (see section 6) |
| `lang_ISO_639_3` | varchar(3) | NOT NULL | FK? `ISO_639_LANG.ISO_639_3` |
| `date_updated` | timestamp | NOT NULL, `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |
| `rel_id` | int(10) **signed** | NOT NULL | Polymorphic FK by `scope`. Physically the last column (differs from installer); signed, unlike `c_metadata.rel_id` |

### 3.5 `ISO_639_LANG` - language master list
MyISAM, utf8. **No primary key**; only non-unique `KEY 639_3 (ISO_639_3)`.

| Column | Type | Null | Notes |
|---|---|---|---|
| `ISO_639_3` | char(3) | NOT NULL | Logical PK (`eng`, `fra`...) |
| `ISO_639_2B` | char(3) | NULL | |
| `ISO_639_2T` | char(3) | NULL | |
| `ISO_639_1` | char(2) | NULL | |
| `Scope` | char(1) | NOT NULL | I / M / S |
| `Type` | text | NOT NULL | Installer: char(1) A/C/E/H/L/S |
| `Ref_Name` | text | NOT NULL | English name |
| `Inverted_Name` | text | NOT NULL | Sort key for dropdowns |
| `Native_Name` | text | NOT NULL | Shown in language dropdowns; falls back to `Ref_Name` when `''` |
| `CI_Name` | text | NOT NULL | Lowercase name (`english`, `francais`); used for theme info files `_theme_info/<CI_Name>.txt` and `lang_find_by_CI_Name()` |
| `activated` | tinyint(1) | NOT NULL | 1 = enabled. **Global, not per-site** |

Rows are loaded by the installer from `config/lang-import.php`. Mixed-case column names and table name (`phsite_ISO_639_LANG`) are case-sensitive on Linux MySQL.

### 3.6 `r_attachments` - content <-> media (many-to-many)
MyISAM, utf8. PK `a_id` (UNSIGNED AI). `content_id` int(10) UNSIGNED NOT NULL (FK? `c_content`); `media_id` int(10) UNSIGNED NOT NULL (FK? `c_media`). No unique `(content_id, media_id)` and no indexes on either FK column. Inserted via hand-built multi-row `INSERT INTO r_attachments` in `add_attachments()`; deleted in `delete_content()` and `delete_media()`.

### 3.7 `r_fields` - which custom fields apply to which scope/type
MyISAM, utf8. PK `rf_id`.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `rf_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `scope` | text | NOT NULL | `types`, `users`, `site` |
| `rf_rel_id` | int(10) UNSIGNED | NULL | types: `s_types.type_id`; site: site_id; users: 0/empty |
| `rf_rel_ref_name` | text | NULL | Denormalized `type_uri_name` |
| `field_id` | int(10) UNSIGNED | NOT NULL | FK? `s_fields.field_id` |
| `field_ref_name` | text | NULL | Denormalized |
| `required` | tinyint(1) | NOT NULL, `0` | |
| `sort_order` | int(10) | NULL | Installer named it `order` |

### 3.8 `r_list_vals` - options for list-type fields
MyISAM, utf8. PK `val_id`.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `val_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `list_id` | int(10) **signed** | NOT NULL | FK? `s_lists.list_id` |
| `list_ref_name` | text | NOT NULL | Denormalized |
| `value` | text | NOT NULL | Stored code (e.g. `AB`) |
| `label` | text | NOT NULL | Display text |
| `lang_ISO_639_3` | char(3) | NULL | One row per value per language |

### 3.9 `r_sites_users` - site membership and admin flag
**InnoDB**, utf8mb4. PK `rel_id` (UNSIGNED AI). `site_id` int(10) UNSIGNED NOT NULL (FK? `s_site_prefs`); `user_id` int(10) UNSIGNED NOT NULL (FK? `s_users`); `admin` tinyint(1) NOT NULL (no default in dump; installer default 0). Login joins `s_users` to this table with `site_id` = configured site, so a user without a row cannot log in. No unique `(site_id, user_id)`.

### 3.10 `s_fields` - custom field definitions
MyISAM, utf8. PK `field_id`.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `field_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `field_ref_name` | text | NOT NULL | Machine name (`body`, `e-mail`...) |
| `field_input_type` | varchar(9) | NOT NULL | Seed values: `text`, `textarea`, `richtext`, `list`, `file`, `directory` |
| `field_validation` | text | NULL | **Pipe-delimited CI rules**, e.g. `valid_email`, `max_length[512]`, `is_natural`, `path_dir` |
| `field_needs_lang` | tinyint(1) UNSIGNED | NOT NULL, `1` | 0 = language independent |
| `list_id` | int(10) UNSIGNED | NOT NULL | FK? `s_lists`; `0` = none (sentinel) |
| `field_allow_multiple` | tinyint(1) UNSIGNED | NOT NULL, `0` | Multi-select -> pipe-delimited value |

### 3.11 `s_labels` - translated labels for fields / types / lists
**InnoDB**, utf8mb4. PK `label_id` (UNSIGNED AI). `scope` text NOT NULL (`field`/`types`/`list`); `rel_id` int(10) UNSIGNED NOT NULL (FK? by scope); `rel_name` text NOT NULL (denormalized machine name; nullable in installer); `label` text NOT NULL; `lang_ISO_639_3` varchar(3) NOT NULL (installer default `'eng'`).

### 3.12 `s_lists` - value list headers
MyISAM, utf8. PK `list_id` (UNSIGNED AI); `list_ref_name` text NOT NULL (seed: `canada-province`, `us-states`).

### 3.13 `s_site_prefs` - one row per site
**InnoDB**, utf8mb4. PK `site_id` (AI). The active site is chosen by `$config['site_id']` in `config/phsite_prefs.php`, which the installer writes (`_write_phsite_prefs()`); it is not stored in the DB.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `site_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `theme` | text | NOT NULL | Folder in `views/themes/` (`clean`, `simple_em`) |
| `timezone` | varchar(100) | NOT NULL, `'America/Toronto'` | Installer default was `America/Vancouver` |
| `default_lang` | varchar(3) | NOT NULL | FK? `ISO_639_LANG.ISO_639_3` |
| `default_content_type` | int(10) UNSIGNED | NOT NULL | FK? `s_types.type_id` |
| `date_created` | date | NOT NULL | Installer: datetime |
| `date_updated` | date | NULL | Never written by `update_site()` |
| `home_content_id` | int(10) UNSIGNED | NOT NULL | FK? `c_content` (0 = none) |
| `home_content_type` | tinyint(10) UNSIGNED | NOT NULL | FK? `s_types.type_id`; **tinyint, max 255** |
| `site_admin_id` | int(10) UNSIGNED | NOT NULL | FK? `s_users` |
| `site_editor_id` | int(10) UNSIGNED | NOT NULL | FK? `s_users` |
| `img_size_th`, `img_size_sm`, `img_size_md`, `img_size_lg` | smallint(5) UNSIGNED | NOT NULL | Image sizes in px (installer defaults 120/255/480/795) |
| `limit_posts` | smallint(20) | NOT NULL | Display width meaningless; installer default 5 |
| `limit_thumbs` | smallint(5) | NOT NULL | Installer default 30 |

### 3.14 `s_types` - content and media types
MyISAM, utf8. PK `type_id`.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `type_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `scope` | text | NOT NULL | `content` / `media` |
| `type_uri_name` | text | NOT NULL | content: `static_page`, `blog_entry`, `blog`, `gallery`; media: `application`, `video`, `audio`, `image`, `text` (matches the first part of the MIME type) |
| `is_index` | tinyint(1) UNSIGNED | NOT NULL, `0` | Listing/index type (e.g. blog) |
| `parent_type` | int(10) UNSIGNED | NOT NULL, `0` | FK? `s_types.type_id` (self); 0 = none |
| `index_home` | tinyint(1) UNSIGNED | NOT NULL, `0` | **Inverted logic**: `0` = omit from home (`list_types()` builds `omit_types_home` from `index_home == 0`) |
| `index_rss` | tinyint(1) UNSIGNED | NOT NULL, `1` | Same inverted logic: `0` = omit from RSS |
| `menu_children` | tinyint(1) UNSIGNED | NOT NULL, `1` | Show children in menu |

### 3.15 `s_users` - CMS users
**InnoDB**, utf8mb4. PK `user_id`.

| Column | Type | Null / Default | Notes |
|---|---|---|---|
| `user_id` | int(10) UNSIGNED | NOT NULL, AI | PK |
| `name_first` | varchar(20) | NOT NULL | |
| `name_last` | varchar(20) | NOT NULL | |
| `username` | varchar(20) | NOT NULL | **No UNIQUE index**; uniqueness only via PHP `username_unique()` (global). **Live check: zero duplicate usernames**, so a UNIQUE index is safe to add in Laravel |
| `password` | varchar(255) | NOT NULL | **Salted SHA-1**: `salt(10 chars of md5) . sha1(salt . plain)` = 50 chars (installer column was varchar(50)); `SALT_LENGTH = 10`; see `User_model::checkPassword()` and `generateHash()` |
| `timezone` | varchar(100) | NOT NULL, `'America/Toronto'` | |
| `default_lang` | varchar(3) | NOT NULL, `'eng'` | CMS UI language |
| `email` | text | NOT NULL | |

## 4. Index summary

| Table | PK | Other indexes |
|---|---|---|
| c_content | content_id | none (none on `parent_id`, `type_id`, `site_id`) |
| c_media | media_id | none (`file_uri` TEXT queried by equality/REGEXP) |
| c_metadata | meta_id | FULLTEXT(`value`) |
| c_titles | title_id | FULLTEXT(`title`,`subtitle`), FULLTEXT(`keywords`) |
| ISO_639_LANG | **none** | KEY `639_3`(`ISO_639_3`), non-unique |
| r_attachments, r_fields, r_list_vals, r_sites_users | PK only | none |
| s_fields, s_labels, s_lists, s_site_prefs, s_types, s_users | PK only | none |

AUTO_INCREMENT is set on every PK except `ISO_639_LANG` (which has none). The dump contains no data and no AUTO_INCREMENT start values.

## 5. Unused / legacy tables and columns

**No whole table is unused.** All 15 tables are referenced in PHP (`models/`, `libraries/MY_Model.php`, `controllers/cms/install.php`, `config/installer.php`).

Tables with partial use:
- `r_sites_users` - `User_model::delete_user()` deletes only from here. A leftover local `$tables = array('r_sites_users','users','users_meta')` hints at planned deletion from `users`/`users_meta`, which do not exist. **`s_users` rows are never deleted**; "deleting a user" only removes site access.
- `ISO_639_LANG` - written only by the installer and by `lang_set_active()`.

Legacy / unused columns and drift:

| Item | Finding |
|---|---|
| `site_id` on `c_content`, `c_media`, `c_metadata`, `c_titles` | Never written by PHP, so every row has the default `1`. Read as a filter only for content and media (`c_titles`/`c_metadata` are never filtered by site). Multi-site is half-implemented |
| `s_site_prefs.date_updated` | Never written |
| `s_site_prefs.site_admin_id`, `site_editor_id` | Stored and loaded; not tied to `r_sites_users.admin` |
| Denormalized names: `c_content.type_uri_name`, `c_metadata.field_ref_name`, `r_fields.field_ref_name` / `rf_rel_ref_name`, `r_list_vals.list_ref_name`, `s_labels.rel_name` | Can go stale if the source name changes |
| `c_content.date_end_expiry` | Stored and loaded; no expiry filtering was found in the models (verify in `controllers/parser.php` and themes) |
| `ISO_639_LANG.ISO_639_2B/2T/1`, `Scope`, `Type` | Loaded into model properties; no functional use found |

## 6. Weird data patterns and gotchas

1. **Comma-separated values**: `c_titles.keywords` is normalised by `csv_normalize()` (`phsite_helper.php`) into `"a, b, c"` (sorted, de-duplicated, comma+space). Read with `explode(',')` for keyword links; searched with `REGEXP '[[:<:]]kw[[:>:]]'`, which is MySQL-only and breaks on MySQL 8.0.4+ (ICU regex). Should become a tags table.
2. **Pipe-delimited values**: `c_metadata.value` for multi-select list fields (`implode('|', $value)` / `explode('|', $fd['value'])` in the content, media, user and setup controllers); `s_fields.field_validation` is also a pipe-delimited rule string.
3. **Polymorphic references without type safety**: `scope` is `text`, unindexed; `c_titles.rel_id` is signed while `c_metadata.rel_id` is unsigned.
4. **Sentinels instead of NULL**: `c_metadata.lang_ISO_639_3 = ''` for language-neutral fields; `s_fields.list_id = 0`; `c_content.parent_id = 0`; `r_fields.rf_rel_id` 0/`''`; `s_site_prefs.home_content_id = 0`; `s_types.parent_type = 0`.
5. **Dates**: `schema.sql` has no `0000-00-00` defaults. **Confirmed live: zero `0000-00-00` values in `c_content.date_end_expiry`** (0 rows matched `CAST(date_end_expiry AS CHAR) LIKE '0000%'`), so no zero-date cleanup is needed for that column. Remaining risks: `c_content.date_created` is `date` but receives `Y-m-d H:i:s`; `date_end_expiry` `''` is converted to `NULL` in `update_content()`, but with non-strict SQL mode other empty date strings would become `0000-00-00`. `date_updated` is nullable in `c_content` but NOT NULL elsewhere; all use `ON UPDATE CURRENT_TIMESTAMP`, so any UPDATE changes it. `s_site_prefs.date_created/date_updated` are `date`, installer used datetime/timestamp.
6. **Charset / encoding**: No table is latin1. MyISAM tables are `utf8` (3-byte); the four InnoDB tables (`r_sites_users`, `s_labels`, `s_site_prefs`, `s_users`) are `utf8mb4`. The connection charset is `utf8`, so 4-byte characters (emoji) cannot be stored in the MyISAM tables. **The PHP code still treats data as latin1**: `utf8_encode()` is applied to metadata values on save (`MY_Model::update_metadata`), to generated URIs (`phsite_helper.php`), and to the entire installer seed SQL (`install.php`); the seed SQL itself contains `CONVERT(_latin1'...' USING utf8)`. Live data was checked for double-encoding: the sample titles in `c_titles` (all 9 rows, e.g. "phSite CMS", "Development", "Features", "Installation", "Virtual machine development environment") are **clean ASCII/UTF-8**. The check `title LIKE '%Ã%'` returned them only because of the accent-insensitive `utf8_general_ci` collation, which treats `Ã` as equal to `A` (matching the "A" in Development, Features, Installation and Virtual); this is **not** actual mojibake. Only titles were sampled, so `c_metadata.value` (saved through `utf8_encode()`) should still be spot-checked before importing into utf8mb4.
7. **Mixed engines**: 11 MyISAM tables (no transactions, no FKs, table locks, not crash-safe) and 4 InnoDB. Multi-table deletes in `delete_content()` / `delete_media()` are not transactional and can leave orphans (titles, metadata, attachments).
8. **Search**: `MATCH(value) AGAINST(...)` on `c_metadata` (MyISAM FULLTEXT, default min word length 4) plus `LIKE '%...%'` on `c_titles`; the FULLTEXT indexes on `c_titles` are not used by `search()`.
9. **Raw SQL / injection**: `$match`, `$temp_lang` and file paths are concatenated into SQL in `MY_Model::search/lang_matches/keyword_search`, `file_model::list_media/count_media_all`, and `content_model::add_attachments`. `xss_clean` is not SQL escaping. Use bound parameters in the rebuild.
10. **Existing bug**: `content_model::get_other_langs()` runs `count(data_id)` on `c_metadata`; no such column exists (PK is `meta_id`), so the query fails. Another leftover: `list_media()` uses `ORDER BY 'file_uri'` (a quoted string literal, so it does not sort).
11. **Installer vs live schema drift** (`schema.sql` is the source of truth): the installer's MySQL DDL is truncated for `c_content`, `r_sites_users`, `s_labels`, `s_site_prefs`, `s_users`; it names the sort column `order` (live: `sort_order`); the `r_fields` seed inserts into `order`; the `s_types` seed omits `is_index`/`parent_type`; the `r_fields` seed contains the same `(types, 2, field 2 body)` row twice (blog_entry/body); the installer checks `$table_count === 15`.
12. **Passwords**: salted SHA-1 with a 10-char salt prefix. Plan a rehash-on-login migration to bcrypt/argon2. `reset_password()` generates and returns a new password. `username` has no unique DB index.
13. **`ISO_639_LANG` has no PK**, mixed-case table/column names, and a table name that is case-sensitive on Linux.
14. **Prefix handling**: Active Record calls get `phsite_` automatically; raw SQL strings in the code use bare names (`c_metadata`, `ISO_639_LANG`, `r_attachments`) and depend on CI's prefix swapping.
15. **Active site is chosen by a PHP config file**, not by the database.

## 7. Suggested Laravel mapping (informational)

| Legacy | Suggested |
|---|---|
| `s_users` + `r_sites_users` | `users` + `site_user` pivot (`is_admin`) |
| `c_content` + `c_titles(scope=content)` | `contents` + `content_translations` (title, slug, subtitle, locale) |
| `c_media` + `c_titles(scope=media)` | `media` + `media_translations` |
| `c_titles.keywords` | `tags` + pivot (per locale) |
| `c_metadata` | `field_values` (morph `fieldable_type/id`, `field_id`, `locale`, JSON for multi values) |
| `s_fields`, `r_fields`, `s_lists`, `r_list_vals` | `fields`, `field_assignments`, `option_lists`, `option_list_items` |
| `s_labels` | translation columns or lang files |
| `s_types` | `content_types`, `media_types` (or one table with `kind`) |
| `r_attachments` | `content_media` pivot (unique + sort) |
| `ISO_639_LANG` | `languages` (PK `code`) |
| `s_site_prefs` | `sites` / `site_settings` |

Add real FKs and unique keys: `(content_id, locale)` on translations, `(fieldable_type, fieldable_id, field_id, locale)` on values, slug per locale, unique `username`, unique `(content_id, media_id)`. Convert all data to utf8mb4 only after checking for double-encoding.

## 8. Open items to verify against live data

- ~~Scope vocabulary for `c_metadata`, `c_titles`~~ **Confirmed**: only `content` and `site` (see section 1). Still unchecked: `r_fields` and `s_labels` scopes.
- ~~Duplicate usernames~~ **Confirmed none**; add UNIQUE `username` in Laravel.
- ~~`0000-00-00` in `date_end_expiry`~~ **Confirmed none**; `date_created` / site pref dates not checked.
- ~~Mojibake in `c_titles`~~ **Confirmed clean** (collation false positive); `c_metadata.value` not yet checked.
- Confirm MySQL strict mode on the Lando DB and whether any rows have `site_id <> 1`.
- Check how `controllers/parser.php` and the themes use `date_end_expiry` and `publish` for public visibility.
