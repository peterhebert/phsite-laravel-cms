# 06b2 – Media Library: external media, edit screen, delete, gotchas

Part of `06-media-and-settings.md`. Continues `06b-media-scan-exif-external.md`. Source: `models/file_model.php`, `controllers/cms/media.php`, `controllers/parser.php`, `views/themes/clean/{inc_attachments,media}.php`. Code reading only.

## 1. External media items
- **Create:** `cms/media/edit` with no id shows an editable `file_uri` text box (label `file_external_uri`), a `mime_type` dropdown of **categories** (`mime_cat` language array) and hidden `external=1`.
- **Stored:** `external=1`, `file_uri` = full URL, `mime_type` = chosen category (not a full MIME; still matches `s_types` by first segment), `date_created` as typed, `publish`. Required: `external`, `file_uri`, `title`. **No URL validation, reachability check or download.**
- **Local vs external:** only the flag `c_media.external`. Local items show a read-only file name and a resolved MIME label.
- **Delete:** `unlink()` only when `external == 0`.
- **Admin preview:** local images via `view_image(img_size_sm)`; external images `<img src=file_uri style="width: {img_size_md/15}em">`.
- **Public:** `inc_attachments.php` link = `BASE_PATH.MEDIA_PATH_ORIG.file_uri` (local) or raw `file_uri` (external); thumbnails only for local images. Theme `media.php`: when `external==1` and `is_video_link()` -> `external_player(file_uri)` (video embed); other external items use the raw URL. `parser.php::_attachment_info()` skips size/server-path work for external items.

## 2. Edit screen (`cms/media/edit/id/{id}/lang/{iso3}`)
Loads `c_media` (filtered by `site_id`), the title for the language, the fields assigned to the media type and `scope='media'` values (same `value_{field_id}` + hidden-array mechanics as `04-custom-fields.md`). Editable: `publish`, `date_created` (shown in the user's timezone), title/subtitle/keywords, custom fields. Save: `update_media()`, `update_title()`, `update_metadata()`. It trusts hidden POST `required`, `field_validation`, `field_needs_lang`, `media_id`, `file_uri`.

## 3. Bulk and delete
- publish/unpublish: one `UPDATE c_media ... WHERE media_id=a OR media_id=b` (no site filter).
- `delete_media()` (non-transactional): unlink file (local) -> delete `c_titles` -> `c_metadata` -> `r_attachments` -> `c_media`.

## 4. Gotchas
1. Scan has write side effects and is also triggered by the upload page.
2. `list_media()` / `count_media_all()` interpolate directory, mime and ids into SQL (injection). `ORDER BY 'file_uri'` is a quoted literal (unsorted). `count_media_all()` builds `media_id != {$id}` from row arrays (bug).
3. Undefined `$filename` in `exif_imagetype`.
4. Upload path traversal and 0777 folders.
5. The extension-only allow list includes `js`, `swf`, `bin`, `dmg`; files are served from the web root.
6. `cache` / `reset_cache` change state; `reset_cache` is a GET.
7. `r_attachments` duplicates are possible.
