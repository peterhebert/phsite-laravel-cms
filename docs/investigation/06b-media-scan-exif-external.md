# 06b – Media Library: directory scan, EXIF/IPTC, external media, edit/delete

Part of `06-media-and-settings.md`. Source: `models/file_model.php`, `controllers/cms/media.php`, `controllers/parser.php`, `views/themes/clean/{inc_attachments,media}.php`. Code reading only.

## 1. Directory scan / sync (`Media::scan()` -> `File_model::get_new_files()` / `list_files()`)
**Listing and registering are one step.**
1. `get_new_files(TRUE)` runs `list_media()`: loads **all** `c_media` rows into `$old_files`, keyed by `file_uri`.
2. `list_files(recursive=TRUE, unique=TRUE)` walks `dir_base` with `opendir/readdir`:
   - ignores names starting with `.`;
   - builds per-file info (name, `file_uri`, size, `filectime`, perms, extension, `path_basename`); directories are collected and recursed;
   - **unique-basename filter:** several files in one folder with the same stem (e.g. `movie.mp4` + `movie.jpg`): `.jpg/.gif/.png` are dropped in favour of the non-image; the image is just the poster. If all are images, the first is kept.
3. For **every** remaining file: `read_file_info()` then `update_file()`:
   - `find_media_by_uri()` (exact `file_uri`): found -> load title/metadata, nothing written;
   - not found -> `update_media()` INSERT into `c_media`; `update_title()` creates a `c_titles` row (scope `media`); `update_metadata()` inserts non-empty IPTC-derived values.
4. "New" files = disk files not in `$old_files` (snapshot from step 1), sorted by `cmp_dirs`, shown with thumbnail/icon and edit link; message `media_scan_x_results` gives the count.

Defaults for a scanned file: `external=0`, `publish=1`, `site_id=1`, title = IPTC title or file name, title language = site/CI default (`lang_find_by_CI_Name()` when `temp_lang` is empty), `date_created` from EXIF/file.

Consequences:
- `list_files()` is also called by `list_dirs_display()` (upload form), so **opening the upload page registers untracked files** too.
- Scan **never removes** rows whose file is gone.
- No dry run; no duplicate (checksum) detection.

## 2. File info, EXIF and IPTC (`File_model::read_file_info()`)
| Step | PHP function | Result |
|---|---|---|
| IPTC | `getimagesize($f, $info)` + `iptcparse($info['APP13'])` | `$iptc` array or FALSE |
| EXIF | `@exif_read_data($f)` | `$exif` array or FALSE |
| Creation date | EXIF `DateTimeOriginal` (raw string, `Y:m:d H:i:s`) -> else EXIF `FileDateTime` -> else `filectime()` | `c_media.date_created` |
| MIME | `@exif_imagetype($filename)` -> image MIME switch; else extension map `mime_types`; else `application/octet-stream` | `c_media.mime_type` |
| Category | `preg_replace('#^([a-z]+)/(.*)$#','$1',mime)` | `image/audio/video/text/application` |

**Bug:** `exif_imagetype($filename)` uses an undefined variable, so detection always falls through to the **extension map**.

IPTC mapping (only when the file has IPTC):
| IPTC tag | Destination |
|---|---|
| `2#005` Object Name (else `2#105` Headline) | `c_titles.title` (scope media) |
| `2#025` Keywords (sorted, unique, `", "`-joined) | `c_titles.keywords` |
| `2#116` Copyright | `c_metadata` field `copyright` |
| `2#080` By-line | field `creator` |
| `2#120` Caption | field `description` |
| `2#092` Sub-location | field `location` |
| `2#090` City | field `city` |
| `2#095` Province/State | field `province_state` |
| `2#101` Country | field `country` |

Field values are written **only if a field with that `field_ref_name` is assigned to the media type**: `_load_meta_fields()` finds `s_types` (scope media, `type_uri_name` = MIME category) then `list_fields_related()`. The live DB has no media-field assignments, so today only title, keywords and date are populated.

EXIF is **not stored** except as `date_created`. Dimensions and size are **not stored** (read with `getimagesize`/`filesize` on demand). `image_helper.php` (~line 278) has a helper returning `array('iptc','exif')` for display; labels are in `language/english/exif_lang.php`.
