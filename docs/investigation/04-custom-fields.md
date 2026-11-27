# 04 – Custom Fields System
> **Rebuild decisions (see `07-stack-and-decisions.md`, which wins on conflict):** keep field *definitions* and *assignments* as tables, but store *values* as JSON on the owning record (language-neutral on the parent row, translatable on the translation row) instead of the polymorphic `field_values` EAV in section 8. Labels use `spatie/laravel-translatable`. No multi-site; 2-letter locales.

> **No data migration (see `07-stack-and-decisions.md` §9):** legacy content is discarded; any "Data migration", "Migration:", "legacy password migration" or import steps in this file are reference only. Defaults are created by Laravel seeders.



Legacy CodeIgniter 1.7.3 / PHP 5.6. Table names are written without the `phsite_` prefix. Paths are relative to `system/application/` unless noted.

## How this was gathered
- **Code read:** `libraries/MY_Model.php` (shared model base with all field, label and metadata functions), `controllers/cms/setup.php` (`fields()`, `field_edit()`, `site_meta_fields()`, `content_type_edit()`, `media_type_edit()`), `controllers/cms/content.php`, `media.php`, `user.php`, `controllers/parser.php`, `models/{site,user,content,file}_model.php`, `libraries/MY_Form_validation.php`, `helpers/phsite_helper.php`, `language/english/form_input_lang.php`, `assets/js/admin_ui/field_edit.js`.
- **Live (curl with an admin session, plus read-only SQL via `lando mysql`):** `cms/setup/fields`, `cms/setup/field_edit/id/1/lang/eng`, `cms/content/edit/id/1/lang/eng`, `cms/setup/site_meta_fields`, `cms/setup/content_type_edit/id/1`, and the live `s_fields`, `r_fields`, `s_labels`, `s_lists`, `c_metadata` rows. REA's browser was not used (see the caveat in `01-sitemap.md`).
- **Not tested:** no POST was sent. Save, validation and delete behaviour is from reading code, not from running it.

---

## 1. Data model

### 1.1 Tables involved

| Table | Role |
|---|---|
| `s_fields` | Field **definition** (one row per field, global). |
| `r_fields` | Field **assignment**: which fields apply to which content type, media type, the site, or users. Holds `required` and `sort_order`. |
| `c_metadata` | Field **values** (EAV): one row per (scope, rel_id, field, language). |
| `s_labels` (scope `field`) | Human label of a field, one row per language. |
| `s_lists` / `r_list_vals` | Options for `list` fields (list labels also in `s_labels`, scope `list`). |

Columns are in `02-database.md` section 3.

### 1.2 `s_fields` columns

| Column | Meaning |
|---|---|
| `field_ref_name` | Machine name. Becomes the **template variable name** on the public site (`$content['body']`). Only `required` is validated; not unique, no character restriction. |
| `field_input_type` | One of the 6 types in 1.3 (`varchar(9)`). |
| `field_validation` | Pipe-delimited CodeIgniter validation string (section 3). |
| `field_needs_lang` | `1` = one value per language (`c_metadata.lang_ISO_639_3` = edit language). `0` = one shared value (`lang_ISO_639_3 = ''`). Form default is 1. |
| `list_id` | `s_lists.list_id`; `0` = none. Meaningful only for `list`. |
| `field_allow_multiple` | `1` = checkboxes (multi-select), `0` = radio buttons. Meaningful only for `list`. |

### 1.3 Supported field types (`field_input_type`)

Defined as `input_types` in `language/english/form_input_lang.php` (and translated in `language/francais/`). **There are exactly six.** There is no date, checkbox or multi-select input type of its own: date is only a *validation rule* (`is_date`) on a text field, and multi-select is `list` + `field_allow_multiple = 1`.

| DB value | Admin label | Rendered on the content edit form as | Stored in `c_metadata.value` |
|---|---|---|---|
| `text` | text | `<input type="text" class="text">` (`form_input`, also the `default:` branch) | raw string |
| `textarea` | textarea | `ph_form_textarea`, cols 38, class `textarea` | raw string |
| `richtext` | rich text editor | same textarea with class `richtext`; TinyMCE attached by `assets/js/admin_ui/tinymce_richtext.js` | HTML string |
| `list` | list of values | `ph_form_list()`: `<span class="radiogroup">` of **radio** (single) or **checkbox** (multiple) inputs named `value_{field_id}[]` | option **code** (`r_list_vals.value`); multiple: `code1\|code2\|code3` |
| `file` | file path | `<select>` of **media attached to this content** (`list_attachments()`); first option "None" = `''` | the **`media_id`** (not a path, despite the label) |
| `directory` | directory path | `<select>` of media-library directories; first option `/` = media root | relative directory path, e.g. `/gallery/trip` or `/` |

Live data uses only `text` (copyright, description) and `richtext` (body). No list field exists, and the live `s_lists` table is empty, while `r_list_vals` holds 128 rows (installer seed for `canada-province` / `us-states`) that are therefore orphaned.

### 1.4 `scope` + `rel_id` attachment model

`r_fields` (assignment) uses `scope` + `rf_rel_id`; `c_metadata` (value) uses `scope` + `rel_id`.

| Assignment `r_fields.scope` | `rf_rel_id` | Screen that edits the assignment | Value `c_metadata.scope` / `rel_id` | Used by |
|---|---|---|---|---|
| `types` | `s_types.type_id` (content **or** media type; `rf_rel_ref_name` = `type_uri_name`) | `cms/setup/content_type_edit/id/{n}`, `cms/setup/media_type_edit/id/{n}` | `content` / `content_id`, or `media` / `media_id` | content form, media form, public pages |
| `site` | site_id (`1`) | `cms/setup/site_meta_fields` | `site` / site_id | `cms/setup/site_metadata/lang/{iso3}` |
| `users` | `0` / empty (all users) | `cms/user/user_meta_fields` | `users` / user_id | user edit form |

Lookup (`MY_Model::list_fields_related()`):
1. Caller sets `$this->scope` (`types`, `site` or `users`) and `$this->temp_id` (type id, for `types`).
2. `SELECT * FROM r_fields LEFT JOIN s_fields ON r_fields.field_id = s_fields.field_id WHERE scope = ? [AND rf_rel_id = ? (types only)] ORDER BY sort_order`. Result is an array **keyed by `field_id` (string)**; `rf_rel_id = 0` becomes `''`.
3. Caller then switches scope to the value scope (`content`/`media`/`users`/`site`), sets `temp_id` to the entity id and calls `load_metadata()` (4.1).

The `site` and `users` branches do not filter on `rf_rel_id`, so the site list is "all r_fields rows with scope site" (one site in practice).

**Live assignments (`r_fields`):**

| rf_id | scope | rf_rel_id | field | required | sort_order |
|---|---|---|---|---|---|
| 1 | site | 1 | description | 0 | 1 |
| 2 | site | 1 | copyright | **1** | 2 |
| 3 / 4 | types | 1 (static_page) | body / description | 0 / **1** | NULL |
| 5 / 6 | types | 2 (blog_entry) | body / description | 0 / 0 | NULL |
| 7 / 8 | types | 4 (gallery) | body / description | 0 / 0 | NULL |

Type 3 (Blog Index) has no field assignments. `sort_order` is NULL on every `types` row (see bug 3 in section 7). Live `s_fields`: 1 `copyright` (text), 2 `description` (text), 3 `body` (richtext); all `field_needs_lang = 1`, no validation, no list. Live `s_labels` (scope field): one `eng` label each (Copyright, Description, Body). Live `c_metadata`: 16 content rows (body + description for 8 items) and 1 site row (`copyright` = "<site owner>"), all `eng`.

---

## 2. Admin: managing field definitions

All in `controllers/cms/setup.php`, class `Setup`. Access is `_authenticate()` in the constructor: any logged-in user reaches these pages (no admin-only check).

### 2.1 List: `GET cms/setup/fields` -> `fields()`
- `Content_model->list_fields()`: `SELECT * FROM s_fields ORDER BY field_ref_name ASC` (alphabetical, **not** `sort_order`).
- For each field it tries an `s_labels` row (scope `field`, admin's language). Found: link text = label and URI gets `/lang/{iso3}`. Not found: text = `field_ref_name`, no `/lang`.
- Output: a "New field" link (`cms/setup/field_edit`) and a `<ul>` of links to `cms/setup/field_edit/id/{id}[/lang/{iso3}]`. Live: Body, Copyright, Description.
- No delete link, no ordering UI, no usage count.

### 2.2 Create / edit: `cms/setup/field_edit[/id/{id}][/lang/{iso3}]` -> `field_edit()`
Same URL for GET (form) and POST (save). Form built in `_form_field_edit()`; page loads `assets/js/admin_ui/field_edit.js`.

**Live form (captured HTML)** `POST cms/setup/field_edit/id/1/lang/eng`:

| Input name | Control | Notes |
|---|---|---|
| `field_id` (hidden) | | empty when creating |
| `label_id` (hidden, **twice**) | | first is the model's `label_id` when the form opens (empty in the capture); second is the loaded label id (`1`). PHP keeps the last duplicate, so the loaded one wins |
| `field_ref_name` | text | machine name |
| `field_input_type` | select | the 6 types of 1.3 |
| `list_id` | select | `0 = None` plus every value list (label from `s_labels` scope `list`) |
| `field_allow_multiple` | select | `0 No`, `1 Yes` |
| `field_needs_lang` | select | `0 No`, `1 Yes` (default `1`) |
| `field_lang` | select | language of the label being edited |
| `field_label` | text | label text for `field_lang` |
| `validation_string` | select | "Data Type": `any value` (empty) plus 17 rules (3.2) |
| `validation_exact` / `validation_min` / `validation_max` | text | length limits |
| `submit` | submit "Save" | |

Sidebar "edit by language" = `lang_meta_menu()`: links to the same URL with `/lang/{iso3}` for each active language. A label is translated by switching language and saving again.

**Client JS (`field_edit.js`):** when the type changes to anything but `list`, sets `list_id` to 0. It also tries to tick `#field_allow_multiple_0`, but that id does not exist (the control is a `<select>`), so it has no effect. The server enforces the reset anyway.

**Server processing (`_process_field_edit()`)** when `submit` is posted:
1. CI `form_validation` rules:
   - `field_ref_name`: `required`
   - `field_input_type`: `required|callback_valid_input`
   - `validation_string`: `callback_valid_valid`
   - `validation_exact` / `_min` / `_max`: `is_natural_no_zero` (empty passes)
   - `field_lang`: `required|is_lang`
   - `field_label`: `required` (a label is mandatory)
   - **`valid_input` and `valid_valid` do not exist anywhere in the code.** `libraries/Form_validation.php` does `if (!method_exists($this->CI, $rule)) continue;`, so these rules are silently skipped. Input type and data type are not validated server-side.
2. On success it copies POST into model properties and calls `update_field()`:
   - `field_merge_validation()` rebuilds `field_validation` (section 3).
   - If `field_input_type != 'list'`: `list_id = 0` and `field_allow_multiple = 0`.
   - `field_id` empty: `INSERT INTO s_fields`, then `field_id = insert_id()`. Otherwise `UPDATE s_fields ... WHERE field_id`.
3. Then `update_label()` writes `s_labels` (`scope='field'`, `rel_id`=field_id, `rel_name`=`field_ref_name`, `label`, `lang_ISO_639_3`=`field_lang`): INSERT if `label_id` empty, else UPDATE by `label_id`.
4. Messages come from `Content_model->messages`; success adds `update_success`. **No redirect after save** (a refresh re-POSTs).
5. A new field is **attached to nothing** until an admin ticks it on a type / site / users screen (2.3).

### 2.3 Assigning, requiring and ordering fields (`r_fields`)
Assignment is **not** on the field screen. Each owner screen has the same table:

| Owner screen | URL | Form names | Order input name |
|---|---|---|---|
| Content type | `cms/setup/content_type_edit/id/{n}` | `field_id[]`, `rf_id[]`, `exists[]`, `required[]` | **`order[]`** |
| Media type | `cms/setup/media_type_edit/id/{n}` | same pattern | **`order[]`** (form ~line 2213; processor reads `sort_order`, line 2269) |
| Site metadata fields | `cms/setup/site_meta_fields` | same | `sort_order[]` (maxlength 3) |
| User profile fields | `cms/user/user_meta_fields` | same | **`order[]`** (form `user.php` ~739; processor reads `sort_order`, line 779) |

Columns: **Field** | **Use for this Type?** (`exists[]` checkbox, value = field_id) | **Required** (`required[]` checkbox, value = field_id) | **Order** (text, 3 chars). It lists **every** field in `s_fields`, merged with current assignments (`list_type_meta_fields()`).

The controller builds a `field_list` (`field_id`, `rf_id`, `rf_rel_id`, `rf_rel_ref_name`, `exists`, `required`, `sort_order`) and calls `update_fields_related()`:
- exists ticked + `rf_id` empty: `INSERT INTO r_fields (scope, rf_rel_id, rf_rel_ref_name, field_id, field_ref_name, required, sort_order)`.
- exists ticked + `rf_id` set: `UPDATE r_fields ... WHERE rf_id`.
- exists unticked + `rf_id` set: `DELETE FROM r_fields WHERE rf_id` (removes only the assignment).
- Writes are independent and non-transactional; failures go to `messages[]` (`rel_insert/update/delete_failure`).

Ordering: reads use `ORDER BY sort_order` ascending (NULLs first in MySQL). The value is whatever was typed in a 3-char box. **No drag-and-drop, no renumbering**; NULLs/ties come back in storage order. The site form casts with `intval()`; the type form stores the raw string.

**Delete a field definition: not implemented.** No UI, controller action or model function deletes from `s_fields`, field labels in `s_labels`, or a field's `c_metadata` rows. Only `r_fields` rows (un-ticking) and `c_metadata` rows (value emptied, 4.3) are ever deleted. The rebuild must define delete semantics.

---

## 3. `field_validation` pipe-delimited rules

### 3.1 Storage format
`s_fields.field_validation` is a CodeIgniter rule string, e.g. `valid_email|min_length[5]|max_length[512]`. The admin form edits it through four controls that `MY_Model` converts both ways.

**Read (`field_parse_validation()`):** `explode('|')`; for each piece:
- if it is a key of `data_types`, it becomes `validation_string` (last one wins);
- the regexes `exact_length[N]`, `min_length[N]`, `max_length[N]` fill `validation_exact/min/max`.

**Write (`field_merge_validation()`):** joins `validation_string`, `exact_length[..]`, `min_length[..]`, `max_length[..]` with `|`.

**Bug:** the exact-length term is built as `'exact_length['.$this->validation_string.']'` (the data-type string, not the number). Saving an exact length stores e.g. `exact_length[alpha]` or `exact_length[]`. Also `field_parse_validation()` calls `count($valid > 0)` (misplaced parenthesis; works by luck).

### 3.2 "Data Type" rules offered (`data_types`, `language/english/form_input_lang.php`)
Empty = "any value". Only **one** data type per field in the UI. Extra pipe terms inserted directly in the DB (such as `max_length[512]` from the installer seed) are still applied when validating.

| Rule | Meaning | Implemented by |
|---|---|---|
| `alpha`, `alpha_numeric`, `alpha_dash`, `numeric`, `integer`, `valid_email`, `valid_emails`, `valid_ip` | CI built-ins | `CI_Form_validation` |
| `is_natural`, `is_natural_no_zero` | natural number (0+ / 1+) | CI built-in |
| `alpha_num_spaces` | letters, digits, space, `_`, `-` | `MY_Form_validation` |
| `path_dir`, `path_file` | exists under `MEDIA_PATH_ORIG` below `DOCUMENT_ROOT` | `MY_Form_validation` |
| `is_date` | `strtotime()` succeeds after replacing `\` and `/` with `-` | `MY_Form_validation` |
| `is_timezone`, `is_lang` | valid timezone / active ISO 639-3 code | `MY_Form_validation` |
| `is_uri` | URI/URL syntax (`uri_exists` also does an HTTP request but is not offered in the list) | `MY_Form_validation` |

### 3.3 When rules run
On every save of an entity with fields (content, media, user, site metadata), the controller adds one rule per assigned field: `value_{field_id}` = `required` (if the **assignment** `required = 1`) `|` the field's `field_validation`.
- In content/media/user saves, both `required[]` and `field_validation[]` are **read from hidden POST inputs**, so they are client-controlled (a tampered POST can drop them). The site metadata save instead loads them from the DB (`list_fields_related()`).
- Rules are added only when the combined string is non-empty.
- Required is **per assignment** (`r_fields.required`), not per field: the same field can be required on Page and optional on Post. Live: `description` is required on Page only; `copyright` is required for the site.
- For list fields with several selections the posted value is an array (`value_N[]`).

---

## 4. Content form rendering and saving

Content is traced below. Media (`media.php`), users (`user.php`) and site metadata (`setup.php::site_metadata`) follow the same pattern with another `scope`.

### 4.1 Loading the field list for an edit page
`cms/content/edit/id/{id}/lang/{iso3}` or `.../edit/type/{type_id}` -> `Content_model::load_content_form()`:
1. Editing: `load_content_object()` + `load_title()`.
2. `temp_id = type_id` (default 1 if none), `scope = 'types'`, `list_fields_related()` -> `field_list` (assigned fields, `sort_order`).
3. Editing: `scope = 'content'`, `temp_id = content_id`, `load_metadata()`. New item: `metadata = field_list` (empty values).

`load_metadata()` (`MY_Model.php`):
```
SELECT c_metadata.*, s_fields.* FROM c_metadata
LEFT JOIN s_fields ON c_metadata.field_id = s_fields.field_id
WHERE c_metadata.scope = ? AND c_metadata.rel_id = ?
  [AND (lang_ISO_639_3 = '{lang}' OR lang_ISO_639_3 = '')]   -- when a language is set
```
Each row is merged into the assigned-field array by `field_id` (`array_merge`; metadata wins). A value row for a field **no longer assigned** to the type is still appended (with `required = 0`), so orphan values keep showing. Assigned fields without a value remain with `meta_id = ''`, `value = ''`. The language filter is built by string concatenation (`temp_lang` comes from the URI): SQL-injection risk.

### 4.2 Rendering (`content.php::_form_edit()`)
Captured from live `cms/content/edit/id/1/lang/eng`, per field:
```html
<input type="hidden" name="field_id[]"         value="3" />
<input type="hidden" name="field_ref_name[]"   value="body" />
<input type="hidden" name="meta_id[]"          value="1" />   <!-- '' when no value row yet -->
<input type="hidden" name="required[]"         value="0" />
<input type="hidden" name="field_validation[]" value="" />
<input type="hidden" name="field_needs_lang[]" value="1" />
<p><label for="body">Body</label>
   <textarea id="body" name="value_3" class="richtext" cols="38" rows="5">...</textarea></p>
<!-- text field: -->
<input type="text" name="value_2" value="..." id="description" class="text" />
```
- Input name is always **`value_{field_id}`** (`value_{field_id}[]` for list controls). Hidden arrays are parallel by index.
- Label: `s_labels` (scope `field`, language = `Site_model->temp_lang`), falling back to `field_ref_name`.
- The whole form's language selector is `meta_lang`.
- The `file` branch reuses `$index` as its loop variable (harmless now, fragile).
- The `file` dropdown lists only media **already attached** to the content, so it cannot be set on a new unsaved item.

### 4.3 Saving (`content.php::_process_edit()` + `MY_Model::update_metadata()`)
1. **Validate** (3.3): title `required`; one rule per field from the POST arrays.
2. If valid: `update_content()`, `update_title()`, then metadata.
3. **Build rows** for each posted `field_id[]`:
   - `value = post('value_'.$fd_id)`;
   - **an array is serialized with `implode('|', $value)`** (multi-select / checkbox);
   - `decode_html_entities($value)` (CI's input filter encodes entities; this reverses it so richtext HTML is stored raw, so **stored HTML is not sanitized**);
   - the definition is re-loaded (`load_field()`) for the real `field_input_type`, `field_validation`, `field_needs_lang`, `field_ref_name`;
   - `lang_ISO_639_3` = `meta_lang` if the **posted** `field_needs_lang[]` is 1, else `''`.
4. **`update_metadata()`** per field (the language is finally decided from the DB definition: `field_needs_lang == 1` -> `temp_lang`, else `''`):

| State | `required == 1` or value != '' | Action |
|---|---|---|
| `meta_id` empty | yes | `INSERT c_metadata (scope, rel_id, field_id, field_ref_name, value, lang_ISO_639_3)` |
| `meta_id` empty | no | nothing |
| `meta_id` set | yes | `UPDATE ... WHERE meta_id` |
| `meta_id` set | no (empty and optional) | `DELETE FROM c_metadata WHERE meta_id` |

   `value` goes through `utf8_encode()` (assumes latin1 input; see `02-database.md` item 6).
5. Success: flash message and redirect to `cms/content/edit/id/{id}/lang/{lang}`. Failure: messages shown on the form.

Risks: `meta_id` comes from POST and is not checked against the entity; no unique key on (scope, rel_id, field_id, lang), so two tabs can create duplicates.

### 4.4 Stored value formats

| Case | Stored value |
|---|---|
| list, single | option code, e.g. `ON` |
| list, multiple | codes joined by `\|`, e.g. `AB\|BC\|ON` (no escaping; the form reads it back with `explode('\|')`; the public side gets the raw string) |
| file | `media_id` as a string |
| directory | relative path from the media root (`/` = root) |
| `field_needs_lang = 0` | `lang_ISO_639_3 = ''`; returned for every language |

---

## 5. Public front-end retrieval (`controllers/parser.php`)

`Parser::_prepare_view()` (about lines 549-593), for a content page:
1. `scope='types'`, `temp_id = type_id`, `list_fields_related()`; then `scope='content'`, `temp_id = content_id`, `load_metadata()` (language filter as in 4.1).
2. For **every row `load_metadata()` returns** (assigned fields and orphan values):
   - `$content_vars[field_ref_name] = value`, so each field is a view variable named after its reference name (`$content['body']`). **Values are output raw** (no escaping).
   - the page's `date_updated` is raised to the newest field `date_updated`;
   - if `field_input_type == 'directory'`: lists the directory (`MEDIA_PATH_ORIG . value`) via `File_model->list_files()` and sets **`$content['dir_listing']`** and **`$content['subdirs']`**;
   - the label (language filtered) goes to `$data['field_labels'][ref_name]`.
3. Themes (`views/themes/{clean,simple_em}/*.php`) read `$content['body']`, `$content['description']`, `$content['dir_listing']`, etc. directly (checked in `clean/blog_entry.php` and `clean/blog.php`).
- `list` fields: raw code(s); no label lookup and no `|` splitting on the public side.
- `file` fields: the raw `media_id`; no URL resolution.
- Site fields (scope `site`) are loaded by `MY_Controller::_load_site_metadata()` (title/subtitle/keywords from `c_titles` scope `site`).
- Feeds (`parser.php` ~796-814): `$entry[field_ref_name] = encode_entities(value)`.
- Search: `MATCH(value) AGAINST(...)` on `c_metadata.value`, so every field value (including list codes and media ids) is searchable.
- Fields share one flat namespace with built-ins (`title`, `author`, `date_created`, `parent_id`, ...); a field with such a name can collide.

### 5.1 Field label localization (`s_labels`)
- `scope='field'`, `rel_id = field_id`, `rel_name` = machine name, `lang_ISO_639_3`.
- `load_label()` filters on `lang_ISO_639_3 = temp_lang` if set, else the admin's session `default_lang`, `LIMIT 1`. If no row exists, the code falls back to `field_ref_name`. **No fallback to the site default language.**
- Only labels are translated. `field_ref_name`, validation and list option **values** are language-neutral; list option **labels** are per language (`r_list_vals.label`, filtered by `temp_lang` in `load_value_list()`).

---

## 6. Other scopes that reuse the same engine

| Feature | Screen | Notes |
|---|---|---|
| Site metadata | `cms/setup/site_metadata/lang/{iso3}`; assignments at `cms/setup/site_meta_fields` | `scope='site'`; also saves title/subtitle/keywords to `c_titles` scope `site`; uses `html_entity_decode` instead of `decode_html_entities`. Live: description (optional, order 1), copyright (**required**, order 2). |
| Users | `cms/user/edit/id/{id}`; assignments `cms/user/user_meta_fields` | `scope='users'`; `load_user_metadata()` contains `$this->temp_id == '';` (a comparison, not an assignment), so `temp_id` is not reset. No user fields in the live DB. |
| Media | `cms/media/edit`; assignments `cms/setup/media_type_edit` | `scope='media'`, same `value_{id}` mechanism; no media metadata in the live DB. |

---

## 7. Gotchas and bugs found

1. **No delete of fields**; no usage report; orphan `c_metadata` rows are kept.
2. **`valid_input` / `valid_valid` callbacks are missing**, so input type and data type are unvalidated.
3. **Ordering is lost on the content-type, media-type and user-field screens:** each form names the sort input `order[]`, but the processors read `post('sort_order')` (`setup.php` 1872 and 2269, `user.php` 779), so the value is never received (from code reading; not confirmed by a POST). This matches the live `r_fields.sort_order` being NULL for every type assignment, while the site screen (form posts `sort_order[]`) produced 1 and 2. Only `site_meta_fields` can currently save an order.
4. **`exact_length` is saved with the wrong parameter.**
5. `required`, `field_validation` and `field_needs_lang` come from hidden POST inputs and are trusted (content, media, user).
6. `decode_html_entities` plus raw output means stored XSS from any editor.
7. `utf8_encode()` on save assumes latin1; check `c_metadata.value` for mojibake before migrating.
8. `field_ref_name` is not unique or restricted; it becomes a template variable.
9. `load_metadata()` concatenates the language code into SQL.
10. No language fallback: a `fra` page shows empty fields for any field lacking a `fra` row (unless `field_needs_lang = 0`).
11. Multi-value `|` serialization is unescaped and not queryable.
12. `field_edit.js` references a non-existent id; the editor has duplicate `label_id` inputs and no redirect after save.
13. `s_lists` is empty while `r_list_vals` has 128 rows; list behaviour here comes from code only.

---

## 8. Suggested Laravel design

### 8.1 Concept mapping

| Legacy | Laravel |
|---|---|
| `s_fields` | `fields` |
| `s_labels` (scope field) | translatable `label` JSON column (or `field_translations`) |
| `r_fields` | `field_assignments` (polymorphic owner + `required`, `position`) |
| `c_metadata` | `field_values` (polymorphic `fieldable`, `locale`, JSON `value`) |
| `s_lists` + `r_list_vals` + labels | `option_lists` + `option_list_items` (translatable label) |
| `field_input_type` | backed enum `FieldType` |
| `field_validation` string | structured JSON `rules` |

### 8.2 Migrations (sketch)

```php
Schema::create('option_lists', function (Blueprint $t) {
    $t->id();
    $t->string('handle')->unique();            // canada-province
    $t->json('label');                         // {"en":"Province","fr":"Province"}
    $t->timestamps();
});

Schema::create('option_list_items', function (Blueprint $t) {
    $t->id();
    $t->foreignId('option_list_id')->constrained()->cascadeOnDelete();
    $t->string('value');                       // code, e.g. AB
    $t->json('label');                         // per locale
    $t->unsignedInteger('position')->default(0);
    $t->unique(['option_list_id', 'value']);
});

Schema::create('fields', function (Blueprint $t) {
    $t->id();
    $t->string('handle')->unique();            // was field_ref_name; ^[a-z][a-z0-9_]*$
    $t->string('type', 20);                    // text|textarea|richtext|list|media|directory
    $t->json('label');                         // translatable
    $t->json('rules')->nullable();             // see 8.3
    $t->boolean('translatable')->default(true);   // was field_needs_lang
    $t->boolean('multiple')->default(false);      // was field_allow_multiple
    $t->foreignId('option_list_id')->nullable()->constrained()->nullOnDelete();
    $t->timestamps();
});

Schema::create('field_assignments', function (Blueprint $t) {
    $t->id();
    $t->foreignId('field_id')->constrained()->cascadeOnDelete();
    $t->string('owner_type');                  // content_type | media_type | site | user (morph map)
    $t->unsignedBigInteger('owner_id')->nullable();   // null for "all users"
    $t->boolean('required')->default(false);
    $t->unsignedInteger('position')->default(0);
    $t->unique(['field_id', 'owner_type', 'owner_id']);
    $t->index(['owner_type', 'owner_id', 'position']);
});

Schema::create('field_values', function (Blueprint $t) {
    $t->id();
    $t->foreignId('field_id')->constrained()->cascadeOnDelete();
    $t->morphs('fieldable');                   // content, media, user, site
    $t->string('locale', 8)->default('');      // '' = language independent
    $t->json('value')->nullable();             // string, array (multi), media id, or path
    $t->timestamps();
    $t->unique(['field_id', 'fieldable_type', 'fieldable_id', 'locale']);
});
```
Use `Relation::enforceMorphMap` with keys `content`, `media`, `user`, `site`, `content_type`, `media_type` so the legacy `scope` vocabulary survives. The owner of a `types` assignment can be a content type or a media type, so the legacy `types` scope splits into `content_type` and `media_type` (decided by `s_types.scope`).

### 8.3 Validation rules as JSON (instead of a pipe string)

```json
{ "data_type": "email", "min": 5, "max": 512, "exact": null }
```

| Legacy | Laravel |
|---|---|
| `required` (assignment) | `required` / `nullable` |
| `alpha`, `alpha_numeric`, `alpha_dash` | `alpha`, `alpha_num`, `alpha_dash` |
| `alpha_num_spaces` | `regex:/^[\pL\pN\s_-]+$/u` |
| `numeric`, `integer` | `numeric`, `integer` |
| `is_natural` / `is_natural_no_zero` | `integer\|min:0` / `integer\|min:1` |
| `valid_email` / `valid_emails` | `email` / custom comma-list rule |
| `valid_ip` | `ip` |
| `is_date` | `date` |
| `is_timezone` | `timezone` |
| `is_lang` | `exists:languages,code` |
| `is_uri` | `url` |
| `path_dir` / `path_file` | custom rule over `Storage::disk('media')` |
| `min_length` / `max_length` / `exact_length` | `min:n` / `max:n` / `size:n` |
| list field | `Rule::in(codes)`; `array` + `*.` rule when `multiple` |
| file (media) | `exists:media,id` |

### 8.4 Eloquent sketch

```php
enum FieldType: string {
    case Text = 'text'; case Textarea = 'textarea'; case Richtext = 'richtext';
    case List = 'list'; case Media = 'media'; case Directory = 'directory';
}

class Field extends Model {
    protected $casts = ['label'=>'array','rules'=>'array','translatable'=>'bool','multiple'=>'bool','type'=>FieldType::class];
    public function optionList() { return $this->belongsTo(OptionList::class); }
    public function assignments() { return $this->hasMany(FieldAssignment::class); }
    public function validationRules(bool $required): array { /* build from the table in 8.3 */ }
}

class FieldAssignment extends Model {
    protected $casts = ['required'=>'bool'];
    public function field() { return $this->belongsTo(Field::class); }
    public function owner() { return $this->morphTo(); }
}

class FieldValue extends Model {
    protected $casts = ['value'=>'array'];
    public function fieldable() { return $this->morphTo(); }
    public function field() { return $this->belongsTo(Field::class); }
}

trait HasCustomFields {
    public function fieldValues() { return $this->morphMany(FieldValue::class, 'fieldable'); }
    abstract public function fieldOwner();    // content type / site / user scope whose assignments apply
    public function assignedFields() {        // replaces list_fields_related()
        return $this->fieldOwner()->assignments()->with('field')->orderBy('position')->get();
    }
    public function customValue(string $handle, ?string $locale = null) { /* locale -> '' -> default locale */ }
    public function customFields(string $locale): array { /* ['body'=>..., 'description'=>...] for templates */ }
}
```

### 8.5 Behaviour decisions for the rebuild

1. **Validate on the server from the definition**, never from hidden POST inputs: rules = `field_assignments.required` + `fields.rules`.
2. **Save** (replacing `update_metadata()`): upsert on the unique key; delete the row when empty and not required (legacy) or store null; use a DB transaction.
3. **Multi-select** as a JSON array, not `|`. One-off migration: `explode('|')` for fields with `field_allow_multiple = 1`.
4. **Locale fallback:** requested locale, then language-independent, then default locale; same for labels.
5. **Output escaping:** Blade escapes by default; sanitize richtext on save (e.g. HTMLPurifier) and render trusted HTML only after that. Do not repeat `decode_html_entities`.
6. **Handles:** unique, slug-like, not equal to reserved template variables (`title`, `subtitle`, `author`, `date_created`, ...), or expose values as `$fields['body']` instead of a flat namespace.
7. **Field delete:** block when values exist, or cascade with explicit confirmation.
8. **Ordering:** `position` per owner with a reorder endpoint that renumbers 1..n, instead of free-text boxes.
9. **Roles:** restrict field-definition screens to admins (legacy lets any logged-in user in).
10. **`file` type** becomes a media relation (id) with a picker over all media (legacy offers only media attached to the content).
11. **Data migration** (`c_metadata` -> `field_values`): `scope` -> morph type; `rel_id` -> fieldable id; `lang_ISO_639_3 = ''` -> `''`; `value` -> JSON; skip rows whose field id no longer exists; spot-check for latin1/utf8 double encoding first; `r_fields.sort_order` NULL -> assign positions by `rf_id`.

### 8.6 Live data in the target shape

```json
{
  "fields": [
    {"handle":"copyright","type":"text","translatable":true,"label":{"en":"Copyright"}},
    {"handle":"description","type":"text","translatable":true,"label":{"en":"Description"}},
    {"handle":"body","type":"richtext","translatable":true,"label":{"en":"Body"}}
  ],
  "assignments": [
    {"owner":"site:1","field":"description","required":false,"position":1},
    {"owner":"site:1","field":"copyright","required":true,"position":2},
    {"owner":"content_type:1","field":"body","required":false,"position":1},
    {"owner":"content_type:1","field":"description","required":true,"position":2},
    {"owner":"content_type:2","field":"body","required":false,"position":1},
    {"owner":"content_type:2","field":"description","required":false,"position":2},
    {"owner":"content_type:4","field":"body","required":false,"position":1},
    {"owner":"content_type:4","field":"description","required":false,"position":2}
  ]
}
```
Positions for the type assignments are invented (the legacy values are NULL).

---

## 9. Open items to verify
- Value-list screens (`cms/setup/lists`, `list_edit`) were read only for how `list` fields consume them.
- No POST was run, so the save and validation paths (including the `exact_length` bug and the skipped callbacks) come from code reading.
- List rendering and multi-value storage were not observed live (no list field exists in this DB).
- `parser.php` gallery paths also use metadata; only the page and feed paths were traced.
- Whether every theme uses `$field_labels` was not checked.
