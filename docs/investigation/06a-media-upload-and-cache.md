# 06a – Media Library: storage, upload, thumbnails, cache

Part of `06-media-and-settings.md`. Legacy CodeIgniter 1.7.3 / PHP 5.6; paths relative to `system/application/`; tables without the `phsite_` prefix. Based on reading `controllers/cms/media.php`, `models/file_model.php`, `helpers/image_helper.php`, `config/mime_info.php`. No upload was run live.

## 1. Storage layout
| Item | Value |
|---|---|
| `MEDIA_PATH_ORIG` (`config/constants.php:60`) | `/media/originals` (relative to web root) |
| `MEDIA_PATH_CACHE` | `/media/cache` (resized copies, mirrors the originals' folder tree) |
| `File_model::$dir_base` | `realpath(ROOT_REL) . MEDIA_PATH_ORIG` |
| `c_media.file_uri` | path relative to `dir_base`, leading `/` (e.g. `/gallery/trip/img1.jpg`); full URL for external items |
| Folders | Real directories. **No folder table**; folder membership is derived from the `file_uri` prefix (`REGEXP '^dir([^/]+)$'`) |

**Environment note:** `media/originals/` does not exist in this checkout (only `media/cache/`). Likely cause of the HTTP 500 on `cms/media/scan` in `01-sitemap.md` (`list_files()` fails on `opendir()`, then reads `File_model->cms_labels`, which `Media::scan()` never sets). Hypothesis, not reproduced.

## 2. Admin screens (`Media` controller)
Constructor calls `_authenticate()`: any logged-in user can use all of them (no admin check).

| URL | Method | Purpose |
|---|---|---|
| `cms/media` | `index()` | redirect to `manage` |
| `cms/media/manage[/lang/{iso3}/title/{text}]` | `manage()` | filtered list; bulk delete / publish / unpublish (delete confirmed by JS `confirm()` setting hidden `confirm=1`, else a confirm form) |
| `cms/media/upload` | `upload()` | upload form + handler |
| `cms/media/scan` | `scan()` | directory sync (see 06b) |
| `cms/media/edit[/id/{id}][/lang/{iso3}]` | `edit()` | edit item or create external link (06b) |
| `cms/media/cache` | `cache()` | confirm + empty cache |
| `cms/media/reset_cache` | `reset_cache()` | empties cache on **GET without confirmation**, regenerates thumbnails for all files |
| `cms/upload` (separate controller) | `Upload::index()` | older editor upload; authenticates inside the method; not traced |

List filters (`_media_form_table()` in `libraries/MY_Controller.php`): title text, language, limit/page, directory, date filter, mime prefix.

## 3. Standard upload (`_process_upload()`)
Form (multipart): `userfile`; `dest_path` (dropdown: `/` + every existing directory); `new_path` (optional new sub-folder).

1. `calculate_max_size()` converts PHP `upload_max_filesize` to KB for CI `max_size`.
2. **Allowed types** = unique sorted **extensions** (keys of `config/mime_info.php` `mime_types`) joined by `|`. Covers documents, archives, images (gif, jpe, jpeg, jpg...), audio/video, text. Check is by extension via CI Upload (plus CI's `mimes.php`); content is not sniffed.
3. `chdir(dir_base)`; `new_path` and `dest_path` concatenated, `//` collapsed. **No `..` traversal check.** Missing folder: `mkdir($p, 0777, true)` then `chmod 0777` at each level; failure calls `exit()`.
4. `Upload->do_upload()` (no overwrite; spaces removed; clash gets numeric suffix).
5. Success: `reset_media_vars()`, set `file_current`/`file_uri`, `read_file_info()` (06b), `update_file()` registers it.
6. Result page: edit link, `img_size_md` preview for images, file name, mime label, width/height.

No per-type size limit, antivirus, re-encoding or EXIF stripping.

## 4. Thumbnails and resizing (`view_image()`)
- Uses CI `image_lib` (GD/ImageMagick per config). `size` = longest side in px, from site prefs `img_size_th|sm|md|lg` (defaults 120/255/480/795).
- Output always JPEG: `{cache_dir}/{filename}_{size}.jpg`; cache dir = original's dir with `MEDIA_PATH_ORIG` -> `MEDIA_PATH_CACHE` (`mkdir 0777`). Theme screenshots -> `/media/cache/theme_screenshots`; other -> `/media/cache/system`.
- `square = TRUE`: centred crop (ratio `crop_ratio`), name gets `_{crop_ratio}`.
- **Lazy**: created on first view if missing and `size <= longest side` (no upscaling; original returned otherwise).
- Returns `<img>` with `getimagesize` dimensions, or just the link (`linkonly`).
- `image/root|browser|embed|ajax_preview` reuse it for the editor picker.
- Posters: for video/audio, a same-name `.jpg` beside the file is thumbnailed (`reset_cache()`).

## 5. Cache invalidation
None on file change. `cms/media/cache` (POST `confirm=1`) runs `File_model::cache_empty()`: recursive delete of every file and empty folder under `/media/cache`; `die()`s if unreadable. Deleting a media item does **not** delete its cached thumbnails.
