# 06c – Media Types, Custom Fields and Content Attachments

Part of `06-media-and-settings.md`. Source: `models/content_model.php` (`list_attachments`, `add_attachments`, `remove_attachments`), `controllers/cms/content.php` (~606-900, 1180-1400), `controllers/parser.php` (`_attachment_info` 859-934), `views/themes/clean/{gallery,inc_attachments}.php`, `models/file_model.php`. Code reading only.

## 1. Media types and their custom fields
- `s_types` rows with `scope='media'`; `type_uri_name` is one of `application, video, audio, image, text` (the MIME category). Edited at `cms/setup/media_types` / `media_type_edit/id/{n}`.
- **Item -> type link is by name, not id:** `File_model::load_type_by_mime()` / `_load_meta_fields()` look up `s_types` where `scope='media'` AND `type_uri_name = <mime category>`. Unknown category = no type = no custom fields. `c_media` has no `type_id` column.
- **Fields on a type:** `r_fields` rows `scope='types'`, `rf_rel_id = s_types.type_id` (`rf_rel_ref_name` = category), with `required` and `sort_order` (see `04-custom-fields.md` 2.3; the order input is lost on this screen).
- **Values:** `c_metadata` `scope='media'`, `rel_id = media_id`, `field_id`, `lang_ISO_639_3` (`''` = language-independent). Read by `load_metadata()` with `lang = X OR lang = ''`.
- **Titles/keywords:** `c_titles` scope `media`, one row per language.
- Live DB: no media-scope `r_fields`, `c_metadata` or `c_titles` rows (`02-database.md`). Of the seven IPTC-mapped field names (06b) only `copyright` and `description` exist as `s_fields`.

## 2. Attachments (`r_attachments`)
Columns: `a_id` (PK), `content_id`, `media_id`. Many-to-many; **no sort column, no caption column, no unique key, no indexes.**

**Admin UI** `cms/content/attachments/{content_id}` (`Content::attachments()`):
1. `_process_attachments()` first deletes rows ticked in `remove[]` (list of `a_id`): `DELETE FROM r_attachments WHERE a_id=x OR a_id=y`.
2. Then inserts `select[]` (media ids) with a hand-built `INSERT INTO r_attachments (content_id, media_id) VALUES (c,m),...` (unescaped).
3. Page: current attachments with remove checkboxes, plus the media table (`_media_form_table(..., show_all=false, 'attach')`) with already-attached ids omitted, so the UI cannot attach the same file twice.
4. Content edit form: "Attachments" fieldset only once the content has an id; shows a "manage/add attachments" link and the list.

**Ordering:** none stored. `list_attachments()` = `SELECT r_attachments.a_id, r_attachments.content_id, c_media.* FROM r_attachments LEFT JOIN c_media ... WHERE content_id=?` with no `ORDER BY` (effectively insertion order). Public array is keyed by `file_uri`.

**Captions:** none per attachment. The displayed caption/title is the media item's own `c_titles` row (title, subtitle, keywords in the content language) plus its media custom fields (e.g. `description`), so it is shared by every content item using the file.

**Deletion coupling:** `delete_media()` removes the media's attachment rows; deleting content removes its rows (`content_model` ~1181). Not transactional.

## 3. Public consumption
- `Parser::_attachment_info()` runs for content pages (`$data['attachments']`, line 596) and for each list entry (`$entry['attachments']`, line 648). Per attachment it builds: all `c_media` columns, `mime_cat`, `extension`, `filename`, title/uri_title/subtitle/keywords (content language), and for local files `path_basename`, `server_path`, `server_directory`, `filesize_bytes`, `filesize_formatted`; then every non-empty media custom value under its `field_ref_name`.
- **Gallery** (`themes/clean/gallery.php`, content type 4): merges `$attachments` with files of the directory chosen in a `directory` custom field (`$content['dir_listing']`, `subdirs`; see `04-custom-fields.md` 5), renders `<ul class="thumbnails">` of `view_image()` at `img_size_th`, each linking to the original with `rel=<mime_cat>`; page size = site pref `limit_thumbs`.
- **Other types** (`inc_attachments.php`): "Attachments" block: thumbnail (local images only), icon by extension/category, link (local `BASE_PATH.MEDIA_PATH_ORIG.file_uri` or external URL), type label, size, description field.
- **`file` custom field:** stores the `media_id`; the picker offers only media attached to that content; the public side outputs the raw id (no URL resolution).
- **Direct media page:** `parser.php` ~456 detects a request for attached media and switches to the `media` view.
- **Feeds** (`feed.php`): attachments become enclosures (`http://{host}{BASE_PATH}{MEDIA_PATH_ORIG}{file_uri}`), `getimagesize` for image dimensions.
