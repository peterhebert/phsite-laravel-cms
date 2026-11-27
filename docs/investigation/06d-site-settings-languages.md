# 06d – Global Site Preferences and Languages

Part of `06-media-and-settings.md`. Source: `controllers/cms/setup.php` (`site_preferences` 43-346, `languages` 1309-1469), `models/site_model.php`, `libraries/MY_Model.php` (`list_langs`, `langs_dropdown`, `lang_matches`, `lang_set_active`), `controllers/parser.php`. Code reading only.

## 1. Site preferences (`cms/setup/site_preferences`)
Model: `Site_model::load_site()` / `update_site()` on `s_site_prefs`. The row used is `$config['site_id']` from `config/phsite_prefs.php`. **No admin check**: any logged-in user can change these.

| Form field | Column | Control | Validation | Meaning |
|---|---|---|---|---|
| `home_content_id` | `home_content_id` | dropdown: "auto generate" (0) + top-level content titles | `required\|is_natural` | Static home page; `0` = auto-generated listing |
| `home_content_type` | `home_content_type` | dropdown: "all types" (0) + content types | `required\|is_natural` | Type listed on the auto home page (tinyint, max 255) |
| `theme` | `theme` | radio list of folders in `views/themes/` that have `_theme_info/{CI_Name}.txt`; shows screenshot `_theme_info/{theme}.jpg` (at `img_size_sm`), title, author, e-mail, website, description | `required\|alpha_dash` | Active theme (`clean`, `simple_em`) |
| `site_timezone` | `timezone` | `timezone_dropdown()` | `required` | Site timezone |
| `site_default_lang` | `default_lang` | activated languages (`langs_dropdown()`: native name else ref name) | `required\|alpha\|exact_length[3]` | Default content language (ISO 639-3) |
| `default_content_type` | `default_content_type` | `types_dropdown()` | `required\|is_natural_no_zero` | Default type for new content |
| `site_admin_id` | `site_admin_id` | users with `admin=1` | `required\|is_natural_no_zero` | "Webmaster" |
| `site_editor_id` | `site_editor_id` | same list | `required\|is_natural_no_zero` | "Editor" |
| `site_date_created` | `date_created` | text | none; blank = now | Site creation date (column is `date`, time lost) |
| `limit_posts` | `limit_posts` | text | `required\|is_natural_no_zero` | **Pagination** for lists/blogs/search/home (`parser.php` 621, 743) |
| `limit_thumbs` | `limit_thumbs` | text | `required\|is_natural_no_zero` | Thumbnails per gallery page |
| `img_size_th/sm/md/lg` | same | text | `required\|is_natural_no_zero` | Longest side in px; defaults 120/255/480/795 |
| `site_id` (hidden) | | | | Target row when present |

Behaviour notes:
- `update_site()` writes all the columns above; `date_updated` is never written. INSERT when `site_id` is empty, else UPDATE.
- **Not part of this screen:** date format, media paths and upload size. Date format is fixed in code (`Y-m-d H:i:s`) with per-user timezone conversion (`convert_time()`); media paths are the constants `MEDIA_PATH_ORIG`/`MEDIA_PATH_CACHE`; upload limit is PHP `upload_max_filesize`; allowed types are in `config/mime_info.php`; URI separator is the `URI_SEPARATOR` constant.
- `Site_model` loads on construction; `load_theme_info()` reads `_theme_info/{CI_Name}.txt` with `file()` and no existence check (warnings if missing).
- **Site metadata** is separate: `cms/setup/site_metadata/lang/{iso3}` stores title/subtitle/keywords in `c_titles` (scope `site`) and assigned fields in `c_metadata` (scope `site`); field assignment at `cms/setup/site_meta_fields` (`04-custom-fields.md`).

## 2. Languages (`cms/setup/languages`, `ISO_639_LANG`)
- Master list `ISO_639_LANG` (ISO 639-3 import) with `activated` 0/1. **Global**, not per site (`02-database.md` 3.5).
- Active = `activated=1`. `list_langs($activeOnly=true)` returns them ordered by `Inverted_Name`; this feeds every language dropdown, the "edit by language" menus, the default-language dropdown and the public language switcher.
- **Toggle UI:**
  1. *Find* form (`search_submit`, field `find`): `lang_matches()` does `LIKE` on `Ref_Name`, `Inverted_Name`, `Native_Name` and `activated = 0`, shown as checkboxes `new_lang[]`. SQL uses the literal table name `phsite_ISO_639_LANG` (hard-coded prefix), and the `or_like` is not grouped with the `activated` condition, so the filter may leak active languages (untested).
  2. *Save* form (`submit`): hidden `enabled_langs` (comma list of active codes) and checkboxes `lang[]` (all active, ticked). Each code in `enabled_langs` not in `lang[]` gets `activated=0`; each `new_lang[]` gets `activated=1`, via `UPDATE ISO_639_LANG SET activated=? WHERE ISO_639_3=?`. If `lang[]` is empty nothing is deactivated (the `is_array` guard), so the last language cannot be removed.
- **Not validated:** deactivating the site default language, a user's `default_lang`, or a language that has content. Existing `c_titles` / `c_metadata` / `s_labels` rows stay but become unreachable in the UI.
- UI labels exist per CI language folder (`language/english`, `language/francais`), selected by `CI_Name`; a language with no folder or theme info file has no UI strings.
- Content is translated by editing with `/lang/{iso3}`; there is no fallback to the default language (`04-custom-fields.md` 5.1).
