# 03 – Custom Fields & Component Blocks (Phase 3)

Implements `specs/03-custom-fields-and-blocks.md` (+ spec 05 §1.4/§3.5 image-size amendment). Strict TDD; all commands through Lando.

## Slice 0 – Packages & config

- `lando composer require stevebauman/purify` → **6.3**; `config/purify.php` published and given a `cms_richtext` profile (allowed tags/attributes, `http/https/mailto` only, links forced `rel="noopener noreferrer"`).
- `config/cms.php`: `reserved_field_handles`, `blocks` (`max_per_page`, `listing_max_items`), `embed_hosts`.
- `config/filesystems.php`: minimal `media` disk (`storage/app/public/media`). Phase 5 owns the media engine, but `MediaPath` and factories already need the disk.

## Slice A – Enums, validation rules & option lists

- `FieldType` helpers (`supportsDataType()`, `supportsLength()`, `usesOptionList()`); new `FieldDataType` enum (17 legacy data types).
- `app/Rules`: `ReservedFieldHandle`, `CharacterLength` (characters, `mb_strlen`; richtext on stripped text), `EmailList`, `MediaPath`, `MediaDirectory`, `SafeLink` (static `SafeLink::isSafe()` is reused at render time), `FieldRulesDefinition`. Messages: `lang/en/cms.php` → `validation.*`.
- `Field::validationRules(bool $required, ?string $attribute)` now maps `min/max/exact` to `CharacterLength` (never Laravel's type-dependent `min:`/`size:`), plus `Field::isLocked()` and `Field::reservedHandles()`. `OptionList::values()` is memoised per instance, `OptionList::fields()` added.
- Actions (`app/Actions/Fields`): `SaveOptionList` (validates, syncs items by `value`, positions 1..n, handle immutable after create, removes dropped items), `DeleteOptionList` (throws `OptionListInUseException`). Both `Gate::authorize('manage-structure')`.
- `app/Filament/Resources/OptionLists/*` (`OptionListResource`, group "Structure", `manage-structure`). Repeater of items with sortable order; the item `value` is disabled for persisted items (`persisted` flag, not dehydrated) and the Action ignores handle changes. `App\Filament\Support\TranslatedLabelInputs` renders locale tabs for labels.
- Directory layout follows the existing `Resources/<Plural>/{Pages,Schemas,Tables}` convention rather than the flat paths in the spec.
- Tests: `tests/Feature/Fields/{CustomFieldValidation,ValidationRules,OptionListActions,OptionListResource}Test.php`.

## Slice B – Field definitions & assignments

- Actions (`app/Actions/Fields`), all `Gate::authorize('manage-structure')` first and transactional:
  - `SaveField` – validates (handle `^[a-z][a-z0-9_]*$`, unique, `ReservedFieldHandle`; labels with a required default-locale entry; `FieldRulesDefinition`), keeps `handle` immutable, overwrites `type/translatable/multiple/option_list_id` with the stored values while `Field::isLocked()`, nulls `multiple`/`option_list_id` for non-list types, stores `rules` as `NULL` when every key is empty (empty keys are dropped, numbers cast to int), writes labels through `setTranslations()`.
  - `DeleteField` – throws `FieldInUseException` while any assignment exists; stored JSON values stay as orphans.
  - `AssignFieldToOwner` (`firstOrNew` on `(field, owner_type, owner_id)` so the NULL-owner `user` case cannot duplicate; appends at `max+1`, then renumbers), `UpdateFieldAssignment` (only `required`), `UnassignFieldFromOwner` (delete + renumber, never touches values), `ReorderFieldAssignments` (ignores foreign ids, renumbers *every* assignment of the owner 1..n; listed ids first, then the rest by position/id).
  - `FieldOwner::validate()` is the single owner check: `content_type`/`media_type` must exist, `site` must be id 1, `user` must be `null`, anything else (including morph aliases like `content`) is rejected with a `ValidationException`.

## Slice C – Dynamic form builder, storage & locale fallback

- **Read side:** `App\Models\Concerns\HasCustomFields` (plus the interface `App\Models\Contracts\CustomFieldOwner`) is used by `Content`, `Media`, `User` and `SiteSettings`. Each model implements `customFieldOwnerType()`, `customFieldOwnerId()` and `customFieldTranslations()`; `SiteSettings` also returns `customFieldLocalesInline() = true` because its translatable values live at `fields.{handle}.{locale}`.
  - `assignedFields()` is one query (with `field.optionList.items`), memoised per instance. `customValue($handle, $locale)` and `customFields($locale)` are the public readers.
  - Algorithm: unassigned handle → `null`; neutral field (or an owner without locales, i.e. users) → stored value; translatable → requested locale, then `Language::defaultCode()`, first **non-empty** value wins. `null`, `''`, whitespace-only and `[]` are empty; `'0'`, `0` and `false` are real values.
  - Translation rows are loaded once (`customFieldTranslationRows()`), so `customFields()` issues no per-field queries. List values that are no longer options are dropped.
- **Write side:** `App\Actions\Fields\SaveCustomFieldValues::handle($owner, $neutral, $translatable = [], $persist = true)`.
  - Definitions come from the database only; client-supplied `required` / `rules` / `type` are never read. Unassigned handles are dropped silently.
  - A neutral handle sent under a locale (or the reverse) throws a `ValidationException` (`cms.validation.wrong_scope`). Locales must be active. A locale without a translation row is skipped.
  - `required` applies per translation row; owners without rows (the site) require the default locale only.
  - Everything is validated before anything is written, and persistence runs in a single transaction.
  - Helpers: `App\Support\CustomFieldValueNormaliser` (trim, empty → `null`, multi-list de-duplication, `/` → `null` for directories, media → int, Purify on richtext), `App\Support\CustomFieldJsonWriter` (merges into `fields`, never replaces; `null` deletes the key; orphans survive) and `App\Support\RichtextSanitiser` (`Purify::config('cms_richtext')`, then every link gets `rel="noopener noreferrer"`).
- **Form side:** `App\Filament\Support\CustomFieldSchemaBuilder` offers `neutral()`, `translatable()` and `for()`.
  - Mapping: `text` → `TextInput` (hints from `data_type`), `textarea` → `Textarea`, `richtext` → `RichEditor` (toolbar limited to the Purify profile, attachments off), single `list` → `Radio` (inline when ≤ 4 options), multiple `list` → `CheckboxList`, `media` → searchable `Select` over non-trashed media, `directory` → `Select` with "/ (root)".
  - Non-default locale inputs show "Falls back to {language} when empty". `Field::localizedLabel()` and `OptionListItem::localizedLabel()` implement the label fallback.

## Slice D – Lean component page builder & Blade rendering

- **`App\Enums\BlockType`** (`hero`, `rich_text`, `media_embed`, `call_to_action`, `content_listing`) owns `label()`, `icon()`, `view()` (`components.blocks.{type}`), `filamentBlock()` and `rules()`. `rules()` is the single source of truth: its keys are the whitelist of `data` keys that survive saving, and `SaveContentBlocks` enforces it server-side. `hero.image_size` and `media_embed.size` (spec 05 §1.4 / §3.5) are validated against the **current** preset handles plus `original` (`Rule::in([...array_keys(SiteSettings::get()->imagePresets()), 'original'])`), so a stale handle fails on save while render still tolerates handles removed later.
- **Form:** `App\Filament\Support\ContentBlocksBuilder::make($statePath)` returns a `Forms\Components\Builder` (collapsible, cloneable, reorderable, `maxItems(cms.blocks.max_per_page)`). The inputs per block live in `ContentBlockSchemas` (keeps the enum declarative). The size `Select`s read `App\Support\ImagePresetOptions::all()` at form render time (`"{handle} — scale 480"` / `"crop 120×120"` + `original`), defaults `large` (hero, visible once an image is picked) and `medium` (embed, visible for `source = media`). `MediaSelect` is the shared searchable picker over non-trashed media (also used by the `media` custom field). ContentResource (Phase 4) will place the builder after `CustomFieldSchemaBuilder::translatable()` inside each locale tab, only when `content_types.has_blocks`.
- **Save:** `App\Actions\Content\SaveContentBlocks::handle(ContentTranslation, ?array)`. `has_blocks = false` → stored blocks returned untouched and the payload ignored; `null`/`[]` → `NULL`; > `cms.blocks.max_per_page` → `ValidationException`; each item must have a known `type` and an array `data`; unknown keys are discarded; strings trimmed (empty → absent); `rich_text.body` goes through `RichtextSanitiser`; `media_embed` keeps only the keys of its chosen source; ids/limit are cast to int. Errors are re-keyed as `content_blocks.{index}.data.{field}`. The result is stored as a plain list of `{type, data}` (Filament's UUID keys are dropped). It is meant to be called by `SaveContentTranslation` (Phase 4) in the caller's transaction.
- **Render:** `<x-content-blocks :translation="$translation" />` (`App\View\Components\ContentBlocks`, view `resources/views/components/content-blocks.blade.php`) renders nothing when `has_blocks` is off or there are no blocks. An unknown type, malformed item or missing view is skipped with `Log::warning('Unknown content block', [type, translation_id])` and never throws. `App\Support\ContentBlockResolver` pre-resolves query data (media for hero/embed — soft-deleted or unpublished media resolve to nothing so the block still renders; the embed URL via `App\Support\EmbedUrl`; the `content_listing` items in a single query for the current + default locale, current locale wins, default locale fills the gaps, published/non-expired only, ordered `newest`/`position`/`title`, `limit` capped by `cms.blocks.listing_max_items`).
- **Views** (`resources/views/components/blocks/{hero,rich_text,media_embed,call_to_action,content_listing}.blade.php`, all `@props(['data'])`): scalars are printed with `{{ }}`; only `rich_text.body` is printed raw (purified on save); `button_url`/`url` are re-checked with `SafeLink::isSafe()` at render (otherwise the button/link is omitted); `media_embed` with `source = url` renders an `<iframe>` only when `EmbedUrl::iframeSource()` accepts the host (`cms.embed_hosts`; YouTube `watch?v=`/`youtu.be` → `/embed/{id}`, Vimeo → `player.vimeo.com/video/{id}`) with `loading="lazy"`, `referrerpolicy="strict-origin-when-cross-origin"` and `sandbox="allow-scripts allow-same-origin allow-presentation"`, otherwise a plain link.
- **`Media`:** minimal `originalUrl()`, `publicUrl(?string $size)` and `altText(?string $locale)` were added so blocks have the one accessor spec 03 §4.5 requires. Until the media engine (Phase 5) lands, `publicUrl()` returns the original URL for every size; Phase 5 replaces its body with the derivative route and adds `width`/`height` attributes (spec 05 §3.5) in the two image views.
- Tests: `tests/Feature/Blocks/{ContentBlocksBuilder,SaveContentBlocks,ContentBlockRendering,ContentBlockEdgeCases}Test.php`.
- **Not done here (Phase 4):** the `ContentResource` form that mounts the builder, `SaveContentTranslation` calling `SaveContentBlocks`, and the public `has_blocks` page routes (acceptance 49 "edit form" and 53/59 "response is 200" are covered at component level, not through a page route, because routes/controllers arrive with Phase 4).

- **Wiring:** `UpdateSiteSettings` sends `fields` and `translatable_fields` through `SaveCustomFieldValues` inside its transaction, so a bad custom value rolls back the whole save. `ManageSiteSettings` gains a "Custom fields" tab (`fields.{handle}` neutral, `translatable_fields.{locale}.{handle}`) only when site fields are assigned, and fills the raw stored values (no fallback inside the form). `SaveUser` calls `SaveCustomFieldValues`; `UserForm` / `EditUser` render and fill the assigned user fields (orphan values are never loaded into the form).
- **Behaviour change from Phase 2:** `UpdateSiteSettings` and `SaveUser` no longer write an arbitrary `fields` payload; unassigned handles are dropped (spec 03 §3.7 step 2). The Phase 2 "merges custom fields" test was updated accordingly.
- Tests: `tests/Feature/Fields/{CustomFieldFallback,CustomFieldSchemaBuilder,CustomFieldStorage,CustomFieldStorageRules,CustomFieldOwners,CustomFieldForms}Test.php`; shared helper `assignCustomField()` in `tests/Pest.php`.

- Filament: `app/Filament/Resources/Fields/*` (`FieldResource`, group "Structure"). The form hides/shows `multiple`, `option_list_id` and the rule inputs based on the live `type`; `type`, `translatable`, `multiple`, `option_list_id` are disabled while locked. `EditField` converts `label` to the `{locale: text}` map before filling and routes saves/deletes through the Actions.
- Shared assignment UI in `app/Filament/Support`: `FieldAssignmentsTable::configure(Table, Closure $owner)` (columns, `required` toggle, "Assign field" header action offering only unassigned fields, "Remove" action with orphan-values warning, drag reorder on `position`) and `FieldAssignmentsRelationManager` (`$relationship = 'fieldAssignments'`, ready to attach to `ContentTypeResource`/`MediaTypeResource` once those exist; visible only for `manage-structure`).
- Pages: `App\Filament\Pages\{SiteFieldAssignments (slug site-fields), UserFieldAssignments (slug user-fields)}` extend `FieldAssignmentsPage` (a `HasTable` page using `InteractsWithTable`; view `resources/views/filament/pages/field-assignments.blade.php`). Both override `reorderTable()` so reordering goes through `ReorderFieldAssignments`, not Filament's raw bulk update.
- Factories: `FieldFactory` states `text/textarea/richtext/list/media/directory/neutral/translatable`; `FieldAssignmentFactory` states `required()` and `forOwner(Model|string, ?int)`.
- Tests: `tests/Feature/Fields/{FieldActions,FieldAssignmentActions,FieldResource,FieldAssignmentScreens}Test.php`.
- Note: `ContentTypeResource`/`MediaTypeResource` do not exist yet (Phases 4/5); the relation manager is covered by a test that mounts it against both owner kinds.

## Seeders & static checks

- `DemoContentSeeder`'s `blocks-demo` page now stores one `hero`, one `rich_text` and one `call_to_action` block that pass `BlockType::rules()`. `OptionListSeeder`/`FieldSeeder` (Phase 1) already satisfy spec 03 §5.3.
- `tests/Feature/Fields/StaticChecksTest.php` covers: no `field_values` table / `fieldable_*` columns and an unchanged morph map, no legacy field concepts (`c_metadata`, `s_fields`, `r_fields`, `field_ref_name`, `exact_length[`, `|` splitting) in code/views/config/database/lang, seeder idempotency with contiguous positions per owner, and the demo blocks round-tripping through `SaveContentBlocks`.

## Verification

`lando php artisan test` → 383 passed; `lando ./vendor/bin/pint --test` and `lando ./vendor/bin/phpstan analyse` → clean.
