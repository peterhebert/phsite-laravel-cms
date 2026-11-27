# Spec 03 – Custom Fields & Component Blocks (Phase 3)

Depends on: `specs/00-architecture-and-stack.md`, `specs/01-database-schema.md`, `specs/02-auth-users-settings.md`.
Sources (read-only): `07-stack-and-decisions.md` (wins on conflict), `04-custom-fields.md` (§2–§4, §7, §8), `06c-attachments.md` §1, `00-MASTER-PLAN.md` Phase 3, `.clinerules` §3.
**Out of scope:** legacy ETL (`c_metadata`, `|`-joined values), a `field_values` table, content/media CRUD screens (Phases 4/5), the media library itself (Phase 5), admin-defined block types, field-value search indexing, orphan-value pruning.

Implementation note: Filament is not yet installed in the repository. Class names follow `Filament\Forms\Components\*` as named in `.clinerules`; at implementation time confirm the installed major with `composer show filament/filament` and `search-docs` (from Filament 4 layout components such as `Section`/`Tabs` live in `Filament\Schemas\Components`). Behaviour, not namespaces, is normative.

---

## 1. Scope & Resolved Decisions

### 1.1 Scope

Phase 3 delivers: (a) admin screens that define fields, value lists and field assignments; (b) the shared engine that turns assignments into Filament inputs, validates and stores values as JSON on owning rows, and reads them back with locale fallback; (c) the component page builder (`content_blocks`) and its Blade rendering.

### 1.2 Reconciliation of `04-custom-fields.md` with `07-stack-and-decisions.md` §5

| # | `04` says | Decision here | Source |
|---|---|---|---|
| 1 | `field_values` polymorphic EAV (`04` §8.2, §8.4 `FieldValue`, `fieldValues()`) | **Dropped.** Values live in JSON `fields` columns: `contents.fields`, `content_translations.fields`, `media.fields`, `media_translations.fields`, `users.fields`, `site_settings.fields` (spec 01). | 07 §5 |
| 2 | `fieldable_type`/`fieldable_id` morph on values | Dropped. Only `field_assignments.owner_type` is polymorphic (spec 01 §2.6, `enforceMorphMap`). | 07 §5 |
| 3 | Labels in `s_labels` | `spatie/laravel-translatable` JSON `label` on `fields`, `option_lists`, `option_list_items`; fallback requested locale → default locale. | 07 §2, §5 |
| 4 | Pipe-string rules; `exact_length` saved with the wrong parameter (`04` §7.4) | JSON `rules` `{data_type, min, max, exact}` mapped to Laravel rules (§3.8). `exact` is its own key, so the bug cannot recur. | 04 §8.3 |
| 5 | Any logged-in user may edit fields | Field, value-list and assignment screens are **Admin only** (`manage-structure`) in every Resource/Page/RelationManager `canAccess()` **and** every Action. Editors still *fill in* assigned fields on content/media. | 07 §3 |
| 6 | `required`/`field_validation`/`field_needs_lang` from hidden POST inputs | Never accepted from the client; rebuilt server-side in `SaveCustomFieldValues` from `fields.rules` + `field_assignments.required`. | 04 §8.5.1 |
| 7 | `\|`-joined multi-values | JSON arrays. | 04 §8.5.3 |
| 8 | Free-text order boxes; `order[]` vs `sort_order` mismatch leaves NULL order (`04` §7.3) | `field_assignments.position` is NOT NULL and renumbered 1..n by `ReorderFieldAssignments` (§3.3/3.4); one mechanism for all four owner kinds. | 04 §8.5.8 |
| 9 | `field_ref_name` unrestricted | `handle` unique, `^[a-z][a-z0-9_]*$`, not reserved, **immutable** (values are keyed by it). | 04 §8.5.6, spec 01 §4.1 |
| 10 | No field delete | Delete blocked while any assignment exists (§5.1). Orphan values stay inert (spec 02 §3.5). | 04 §8.5.7 |
| 11 | `file` type, picker limited to media attached to the content | Enum case `FieldType::Media` (stored `media`); picker offers **all** non-trashed media; value = media id (integer). | 04 §8.5.10 |
| 12 | No locale fallback (`04` §7.10) | requested locale → default locale; empty values count as missing (§3.6). | 04 §8.5.4 |
| 13 | Unsanitised richtext, `decode_html_entities` | `stevebauman/purify` on save; Blade escapes everything else. | 04 §7.6 |
| 14 | Data migration of `c_metadata` | None. | `.clinerules` §1, 07 §9 |

### 1.3 Further resolved decisions

| # | Topic | Decision |
|---|---|---|
| 1 | Field types | Exactly the six `FieldType` cases of spec 01 §2.2: `text`, `textarea`, `richtext`, `list`, `media`, `directory`. Dates are a `text` field with `data_type = date`. |
| 2 | Locked attributes | `type`, `translatable`, `multiple`, `option_list_id` cannot change while the field has assignments (they would strand stored values). `handle` never changes. `label` and `rules` stay editable. |
| 3 | Hybrid pages | Structured fields (assignments) **plus** `content_blocks` when `content_types.has_blocks = true`. Blocks are per translation. Block types are code-defined (`BlockType` enum). |
| 4 | Shared engine | One `CustomFieldSchemaBuilder` (form), one `SaveCustomFieldValues` (validate/split/purify/persist), one `HasCustomFields` trait (read) for owners `content_type`, `media_type`, `site`, `user`. |
| 5 | Required on translations | A required translatable field is required in **each translation row being saved**. For `site` (no translation rows) it is required for the default locale only. |
| 6 | Packages | None beyond spec 00 §4.4. Sorting uses Filament `reorderable()` / `Repeater::orderColumn()`; `spatie/eloquent-sortable` is not added. |

---

## 2. Database Schema & Eloquent Models

### 2.1 Migrations

**No new tables and no new columns.** Phase 3 uses `fields`, `field_assignments`, `option_lists`, `option_list_items`, the `fields` JSON columns and `content_translations.content_blocks` exactly as in spec 01 §2.3. Confirmations (edit existing migrations only if they differ):

- `fields.option_list_id` is `restrictOnDelete()`; `fields.rules` nullable JSON.
- `field_assignments.position` is `unsignedInteger NOT NULL default 0`; Actions always write ≥ 1.
- `option_list_items.value` ≤ 100 chars, unique per list.

`fields.rules` contract (nullable; absent key = no constraint):

```json
{ "data_type": "email", "min": 5, "max": 512, "exact": null }
```

### 2.2 Enums (`app/Enums`)

```php
enum FieldType: string {   // cases per spec 01; helpers added here
    public function supportsDataType(): bool { return $this === self::Text; }
    public function supportsLength(): bool { return in_array($this, [self::Text, self::Textarea, self::Richtext], true); }
    public function usesOptionList(): bool { return $this === self::List; }
}

enum FieldDataType: string {
    case Alpha = 'alpha'; case AlphaNumeric = 'alpha_numeric'; case AlphaDash = 'alpha_dash';
    case AlphaNumSpaces = 'alpha_num_spaces'; case Numeric = 'numeric'; case Integer = 'integer';
    case Natural = 'natural'; case NaturalNoZero = 'natural_no_zero';
    case Email = 'email'; case Emails = 'emails'; case Ip = 'ip';
    case Date = 'date'; case Timezone = 'timezone'; case Language = 'language';
    case Url = 'url'; case PathDir = 'path_dir'; case PathFile = 'path_file';
}

enum BlockType: string {
    case Hero = 'hero'; case RichText = 'rich_text'; case MediaEmbed = 'media_embed';
    case CallToAction = 'call_to_action'; case ContentListing = 'content_listing';
}
```

`FieldDataType` mirrors the legacy `data_types` list (`04` §3.2). `BlockType` gains `filamentBlock()` and `rules()` (§4).

### 2.3 Models (additions to spec 01 §2.5)

| Model | Additions |
|---|---|
| `Field` | `validationRules(bool $required, ?string $attribute = null): array` (refines spec 01; `$attribute` defaults to `handle`); `isLocked(): bool` = `assignments()->exists()`; `static reservedHandles(): array` from `config('cms.reserved_field_handles')`. |
| `FieldAssignment` | `scopeForOwner(Builder $q, string $ownerType, ?int $ownerId)` ordered by `position`, then `id`; `owner(): MorphTo`. |
| `OptionList` | `items()` = `hasMany(OptionListItem)` ordered by `position`, `id`; `values(): array<int,string>` (memoised per request). |
| `OptionListItem` | translatable `label`; `list()`. |
| `Content`, `Media`, `User`, `SiteSettings` | `use HasCustomFields` (§3.6). |
| `ContentTranslation` | `content_blocks` cast `array`; `renderableBlocks(): array` (§4.5). |

`config/cms.php` (new):

```php
return [
    'reserved_field_handles' => [
        'id', 'title', 'subtitle', 'slug', 'path', 'author', 'locale', 'status', 'parent', 'parent_id',
        'type', 'fields', 'content_blocks', 'meta_description', 'published_at', 'expires_at',
        'created_at', 'updated_at', 'date_created', 'date_updated', 'children', 'tags', 'media',
        'dir_listing', 'subdirs', 'name', 'email', 'password', 'role',
    ],
    'blocks' => ['max_per_page' => 50, 'listing_max_items' => 24],
    'embed_hosts' => ['www.youtube.com', 'youtube.com', 'youtu.be', 'player.vimeo.com', 'vimeo.com'],
];
```

The reserved list replaces the legacy flat-namespace collision (`04` §5, §7.8). Values are exposed to templates as `$fields['handle']`, never as top-level view variables.

`config/purify.php` gets a `cms_richtext` profile: allowed `p, br, strong, em, u, s, a[href|title|target|rel], ul, ol, li, blockquote, h2, h3, h4, pre, code, hr, img[src|alt|width|height], figure, figcaption, table, thead, tbody, tr, th, td`; URI schemes `http, https, mailto`; links forced `rel="noopener noreferrer"`. `config/translatable.php`: `fallback_locale` = `config('app.locale')`, `fallback_any = false`.

### 2.4 Custom validation rules (`app/Rules`)

| Rule | Purpose |
|---|---|
| `ReservedFieldHandle` | fails when the handle is in `Field::reservedHandles()` (case-insensitive) or equals an active locale code |
| `CharacterLength` | `mb_strlen` check with `min`/`max`/`exact`, so length means characters regardless of `data_type` (legacy `min_length` semantics); richtext measured on `strip_tags()` text |
| `EmailList` | comma-separated list, each item a valid email (`valid_emails`) |
| `MediaPath` | for `path_dir`/`path_file`: no `..`, no leading `/`, exists on `Storage::disk('media')` |
| `MediaDirectory` | for `directory` fields: `null`/`''` (root) or a value equal to a known `media.directory`; rejects `..` |
| `FieldRulesDefinition` | validates a `fields.rules` object against the field's `type` (§3.1) |
| `SafeLink` | `http`/`https` URL or app-relative path starting with a single `/`; rejects `javascript:`, `data:`, `//host` |

---

## 3. Admin (Filament) Flows & the Dynamic Form / Validation Engine

All structure screens: navigation group "Structure", `canAccess()` = `Gate::allows('manage-structure')`, route returns 403 for Editors, hidden from navigation (spec 00 §3.2).

### 3.1 `FieldResource` (`app/Filament/Resources/FieldResource.php`)

Pages `ListFields`, `CreateField`, `EditField`; model `Field`.

**Table:** `label` (admin locale with fallback), `handle` (monospace, searchable), `type` badge, `translatable`/`multiple` icons, `assignments_count` (`withCount`), default sort `handle`. Filters: `SelectFilter` on `type`; `TernaryFilter` on `translatable`. Row actions: Edit, Delete (§5.1). No bulk delete.

**Form:**

| Input | Component | Rules / behaviour |
|---|---|---|
| `handle` | `TextInput` | create: `required\|max:100\|regex:/^[a-z][a-z0-9_]*$/\|unique:fields,handle` + `ReservedFieldHandle`; edit: disabled, not dehydrated |
| `type` | `Select` (`FieldType`) | `Rule::enum(FieldType::class)`; disabled when `$record?->isLocked()` |
| `label` | locale `Tabs`, one `TextInput` per active language writing `label.{code}` | default-locale input required, max 255 |
| `translatable` | `Toggle`, default true | disabled when locked |
| `multiple` | `Toggle` | visible only for `list`; forced false for other types; disabled when locked |
| `option_list_id` | `Select` over `OptionList` | visible and `required` only for `list`; nulled for other types; disabled when locked |
| `rules.data_type` | `Select` (`FieldDataType`, empty = any value) | visible only for `text` |
| `rules.min` / `max` / `exact` | numeric `TextInput` | visible for `text`, `textarea`, `richtext`; `integer\|min:1\|max:65535` |

`rules` is stored `null` when every key is empty, otherwise only non-empty keys. `FieldRulesDefinition` enforces: `data_type` only for `text`; `exact` mutually exclusive with `min`/`max`; `min <= max`; no keys for `list`, `media`, `directory`.

Spatie caveat: `EditField::mutateFormDataBeforeFill()` replaces `label` with `$record->getTranslations('label')`; `SaveField` writes through `setTranslations()` so removed locales are dropped deliberately.

### 3.2 `OptionListResource` (`app/Filament/Resources/OptionListResource.php`)

Pages list/create/edit; model `OptionList`.

- **Table:** `label`, `handle`, `items_count`, `fields_count` ("used by"). Delete blocked when `fields_count > 0` (FK `restrictOnDelete`; the Action checks first and throws `OptionListInUseException`, shown as a notification).
- **Form:** `handle` (`required|max:100|regex:/^[a-z][a-z0-9_-]*$/|unique`, immutable after create); `label` as §3.1; and
  `Repeater::make('items')->relationship('items')->orderColumn('position')->reorderable()->reorderableWithButtons()->collapsible()->itemLabel(fn (array $s): ?string => $s['value'] ?? null)` with per-item inputs:
  - `value` — `required|max:100|regex:/^[A-Za-z0-9._-]+$/`, unique within the list (`->distinct()` plus a DB check ignoring the item), **immutable on existing items** (stored values reference it);
  - `label` — locale tabs, default locale required.
- **Sorting fix (`04` §7.3):** the repeater writes `position` 1..n from visual order on save; no free-text order box. New items append at `max(position)+1`.
- Removing an item that stored values still reference is allowed; those values fail `Rule::in` on the owner's next save and are ignored on render (§3.6 `isKnownOption`).

---

### 3.3 Field assignment screens (ContentType, MediaType, SiteSettings, Users)

One shared table definition, `App\Filament\Support\FieldAssignmentsTable::configure(Table $table, Closure $ownerQuery)`, used by:

| Owner | Where | Owner key |
|---|---|---|
| `content_type` | `FieldAssignmentsRelationManager` on `ContentTypeResource` (`$relationship = 'fieldAssignments'`) | `content_type`, type id |
| `media_type` | same RelationManager class on `MediaTypeResource` | `media_type`, type id |
| `site` | page `App\Filament\Pages\SiteFieldAssignments` (slug `site-fields`) | `site`, `1` |
| `user` | page `App\Filament\Pages\UserFieldAssignments` (slug `user-fields`) | `user`, `NULL` |

`ContentTypeResource`/`MediaTypeResource` (spec 00 §3.1) may not exist yet; Phase 3 then delivers the reusable RelationManager and the two pages, and the Resources attach the RelationManager when built. Both pages implement `HasTable` via a shared `InteractsWithFieldAssignments` concern.

**Columns:** `position`, `field.label`, `field.handle`, `field.type` badge, `field.translatable` icon, `required` (`ToggleColumn`). `->reorderable('position')`, default sort `position` then `id`.

**Header action "Assign field":** `Select` over fields **not yet assigned** to the owner, plus a `required` toggle → `AssignFieldToOwner`.
**Row actions:** toggle required → `UpdateFieldAssignment`; "Remove" (confirmation stating that stored values remain as inert orphans) → `UnassignFieldFromOwner`.

**Fixes versus legacy (`04` §2.3, §7.3):**

- Legacy listed every field with an "exists" checkbox and a free-text order box and wrote independent non-transactional rows. Here assign / unassign / reorder are separate transactional Actions, each followed by renumbering.
- `ReorderFieldAssignments::handle(string $ownerType, ?int $ownerId, array $orderedIds = [])` ignores ids that do not belong to the owner (no reordering of foreign rows), then renumbers **every** assignment of the owner `1..n`, ties broken by `id`. NULL or duplicate positions cannot persist. One sort input (`position`) serves all four owners, removing the `order[]`/`sort_order` mismatch.
- Owner existence is validated: `content_type`/`media_type` ids must exist; `site` must be id 1; `user` must be `null`.

### 3.4 Actions (`app/Actions/Fields`)

Every Action starts with `Gate::authorize('manage-structure')` (server-side, never UI-only) and wraps multi-row work in `DB::transaction`.

| Action | `handle()` | Behaviour |
|---|---|---|
| `AssignFieldToOwner` | `(Field $field, string $ownerType, ?int $ownerId, bool $required = false): FieldAssignment` | owner alias one of `content_type, media_type, site, user`; `updateOrCreate` on `(field_id, owner_type, owner_id)` (closes the NULL-owner uniqueness gap, spec 01 §2.3 #06); new rows get `max+1`; then renumber |
| `UpdateFieldAssignment` | `(FieldAssignment $a, bool $required): FieldAssignment` | updates `required` only |
| `UnassignFieldFromOwner` | `(FieldAssignment $a): void` | delete + renumber; never touches stored values |
| `ReorderFieldAssignments` | see §3.3 | contiguous renumber |
| `SaveField` | `(?Field $field, array $data): Field` | strips locked attributes when `isLocked()`; nulls `multiple`/`option_list_id` for non-list types; normalises `rules`; `setTranslations('label', …)` |
| `DeleteField` | `(Field $field): void` | §5.1 |
| `SaveOptionList` | `(?OptionList $list, array $data, array $items): OptionList` | syncs items by `value`, positions 1..n |
| `DeleteOptionList` | `(OptionList $list): void` | blocked when in use |

---

### 3.5 `CustomFieldSchemaBuilder` (form engine)

`App\Filament\Support\CustomFieldSchemaBuilder` is the engine behind `CustomFieldSchema::for()` named in spec 02 §3.5 (that entry point is kept and delegates here).

```php
final class CustomFieldSchemaBuilder
{
    /** @return list<Component> language-neutral inputs; state path "{$prefix}.{handle}" */
    public static function neutral(string $ownerType, ?int $ownerId, string $statePathPrefix = 'fields'): array;

    /** @return list<Component> translatable inputs for one locale; state path "{$prefix}.{handle}" */
    public static function translatable(string $ownerType, ?int $ownerId, string $locale, string $statePathPrefix): array;

    /** @return list<Component> all assigned fields (users, site): neutral flat, translatable nested by locale */
    public static function for(string $ownerType, ?int $ownerId): array;
}
```

- Source: `FieldAssignment::forOwner($ownerType, $ownerId)->with('field.optionList.items')->get()` ordered by `position`. No assignments → empty array (callers render no section).
- Label: `$field->getTranslation('label', …)` with fallback; `required` from `field_assignments.required`; Filament-side `->rules()` come from `Field::validationRules()` (UX only; authoritative validation is §3.7).
- A translatable input in a non-default locale tab shows the hint "Falls back to {default language name} when empty".

**Mapping of all six `FieldType` cases:**

| `FieldType` | Filament component | State shape | Notes |
|---|---|---|---|
| `text` | `TextInput` | string | `->email()`/`->url()`/`->numeric()`/`->integer()` hints from `data_type`; `maxLength` from `rules.max`/`exact`, default 255 |
| `textarea` | `Textarea` (rows 4) | string | `maxLength` from rules, default 65535 |
| `richtext` | `RichEditor`, toolbar limited to the Purify profile (bold, italic, underline, strike, link, h2, h3, bulletList, orderedList, blockquote, codeBlock, undo, redo); file attachments disabled until Phase 5 supplies the picker | HTML string | editor-side restriction is UX only; sanitised on save |
| `list` single | `Radio` from `OptionList::items` (label in admin locale, fallback default) | string (item `value`) | `->inline()` when ≤ 4 options |
| `list` `multiple` | `CheckboxList` | `list<string>` | JSON array |
| `media` | `Select` `->searchable()->getSearchResultsUsing()->getOptionLabelUsing()` over non-trashed `media` (title in admin locale, else filename) | `int\|null` | all media, not only attached (`04` §8.5.10) |
| `directory` | `Select` over `Media::query()->distinct()->pluck('directory')` plus "/ (root)" | `string\|null` (`null` = root) | stored without leading slash |

`translatable = false` fields render once, outside locale tabs, via `neutral()`; `translatable = true` fields render once per locale tab via `translatable()`.

### 3.6 `HasCustomFields` (read side, locale fallback)

`App\Models\Concerns\HasCustomFields`, used by `Content`, `Media`, `User`, `SiteSettings`. Each model implements:

```php
abstract public function customFieldOwnerType(): string;      // 'content_type' | 'media_type' | 'user' | 'site'
abstract public function customFieldOwnerId(): ?int;          // type id | media type id | null | 1
abstract public function customFieldTranslations(): ?HasMany; // translations() or null (user, site)
```

| Model | Owner alias / id | Neutral values | Translatable values |
|---|---|---|---|
| `Content` | `content_type` / `content_type_id` | `contents.fields` | `content_translations.fields` (flat `{handle: value}`) |
| `Media` | `media_type` / `media_type_id` (null type → no fields) | `media.fields` | `media_translations.fields` (flat) |
| `User` | `user` / `null` | `users.fields` (flat; `translatable` ignored) | — |
| `SiteSettings` | `site` / `1` | `site_settings.fields.{handle}` | `site_settings.fields.{handle}.{locale}` (spec 02 §3.5) |

Methods:

```php
public function assignedFields(): Collection;                      // FieldAssignment + field, ordered; memoised per instance
public function customValue(string $handle, ?string $locale = null): mixed;
/** @return array<string, mixed> handle => value, ASSIGNED fields only */
public function customFields(?string $locale = null): array;
```

**Resolution algorithm (`customValue`):**

1. Find the assignment for `$handle`. Not assigned → `null` (orphans never exposed).
2. `translatable = false` (or owner `user`) → return the neutral value; no locale logic.
3. `translatable = true`: candidates = `$locale ?? app()->getLocale()`, then `Language::defaultCode()` (de-duplicated). Return the first candidate whose value is **not empty**. Empty means `null`, `''`, whitespace-only string or `[]`; `0`, `'0'` and `false` are **not** empty.
4. Nothing found → `null`.

Translation rows are loaded once (`translations` keyed by locale) so `customFields()` issues no per-field queries. `isKnownOption()` drops `list` values no longer in the option list. Templates receive `$fields = $content->customFields($locale)`; richtext is printed raw (`{!! !!}`) only because it was purified on save.

---

### 3.7 `SaveCustomFieldValues` (write side)

`App\Actions\Fields\SaveCustomFieldValues`, constructor-injected validator factory and Purify.

```php
public function handle(
    Model $owner,                      // Content | Media | User | SiteSettings (HasCustomFields)
    array $neutralValues,              // handle => raw value
    array $translatableValues = [],    // locale => (handle => raw value)
    bool $persist = true,
): array;                              // ['neutral' => [...], 'translations' => [locale => [...]]], validated + normalised
```

Steps, in `DB::transaction` when `$persist`:

1. **Definitions from the database only.** Load assignments for the owner; ignore any request-supplied `required`, `rules`, `translatable`, `type`.
2. **Partition** by `field.translatable`. A neutral handle supplied under a locale (or vice-versa) → `ValidationException` (`custom_fields.wrong_scope`). Unassigned handles are dropped silently (never stored; tolerates stale browser tabs).
3. **Validate** with `Validator::make()`: neutral → `$field->validationRules($assignment->required, $handle)`; translatable, per locale in the payload → same rules with attribute `{locale}.{handle}`. Locales must be active (`Language::activeCodes()`). Required semantics per §1.3 #5. Attribute names in messages are translated labels. Any failure throws `ValidationException` and **nothing is written**.
4. **Normalise:** strings trimmed (richtext untouched except purify); `''`, whitespace-only and `[]` → `null`; `list` multiple → `array_values(array_unique())`; `media` → `int`; `directory` `'/'`/`''` → `null`.
5. **Sanitise richtext:** `Purify::config('cms_richtext')->clean($value)` for every `FieldType::Richtext` value, after validation, before storage. Text/textarea are stored as typed (escaped on output).
6. **Merge, never replace the whole JSON:**
   - neutral → `owner.fields = array_replace($existing ?? [], $neutral)`;
   - translatable on `Content`/`Media` → per locale, the matching translation row's `fields = array_replace($existing ?? [], $values[$locale])`; a locale without a translation row is skipped (the translation Action creates the row first);
   - translatable on `SiteSettings` → `fields[$handle][$locale] = $value`;
   - `null` **deletes the key** (no `null`/`""` stored; `04` §4.3);
   - orphan keys are left untouched (spec 02 §5.5 #42).
7. Save through the model so the `site_settings` cache hook fires; return the normalised arrays.

Tamper resistance: because rules are rebuilt here, a modified Livewire payload cannot drop `required`, inject an option outside the list, store a non-existent media id or switch a field's scope.

### 3.8 Rule mapping (`Field::validationRules`) – `04` §8.3

`validationRules(bool $required, ?string $attribute = null)` returns `array<string, array<int, mixed>>`: key `$attribute`, plus `"$attribute.*"` for array items. First element is always `required` or `nullable`.

| Type | Rules |
|---|---|
| `text` | `string`, `max:255` unless `rules.max`, `CharacterLength`, plus the data-type rule below |
| `textarea` | `string`, `max:65535` unless `rules.max`, `CharacterLength` |
| `richtext` | `string`, `max:200000` on raw HTML unless `rules.max`; `CharacterLength` on `strip_tags()` text |
| `list` single | `string`, `Rule::in($optionList->values())` |
| `list` multiple | `array` (+ `min:1` when required); items `string`, `Rule::in($values)` |
| `media` | `integer`, `Rule::exists('media', 'id')->whereNull('deleted_at')` |
| `directory` | `string`, `max:700`, `MediaDirectory` |

**`rules.data_type` (text only):**

| `FieldDataType` | Legacy | Laravel |
|---|---|---|
| `alpha` | `alpha` | `alpha` |
| `alpha_numeric` | `alpha_numeric` | `alpha_num` |
| `alpha_dash` | `alpha_dash` | `alpha_dash` |
| `alpha_num_spaces` | `alpha_num_spaces` | `regex:/^[\pL\pN\s_-]+$/u` |
| `numeric` / `integer` | same | `numeric` / `integer` |
| `natural` | `is_natural` | `integer`, `min:0` |
| `natural_no_zero` | `is_natural_no_zero` | `integer`, `min:1` |
| `email` | `valid_email` | `email:rfc` |
| `emails` | `valid_emails` | `EmailList` |
| `ip` | `valid_ip` | `ip` |
| `date` | `is_date` | `date` |
| `timezone` | `is_timezone` | `timezone` |
| `language` | `is_lang` | `Rule::exists('languages','code')->where('is_active', true)` |
| `url` | `is_uri` | `url:http,https` |
| `path_dir` / `path_file` | same | `MediaPath` (directory / file) |

`min`/`max`/`exact` map to `CharacterLength`, never to Laravel's type-dependent `min:`/`max:`/`size:` — `data_type = integer, min = 3` means "at least 3 characters", as legacy `min_length`. `required = true` with an empty value → `required` error; `required = false` with an empty value → `nullable` short-circuits all other rules.

---

## 4. Lean Component Page Builder

### 4.1 When it appears

`ContentResource` (Phase 4) shows the builder inside each locale tab **only when `$content->type->has_blocks` is true** (spec 01 §2.3 #03). Each tab contributes `CustomFieldSchemaBuilder::translatable(...)` first (structured fields), then the builder bound to `translations.{locale}.content_blocks`. When `has_blocks` is false the builder is hidden and `SaveContentBlocks` ignores any `content_blocks` key; existing stored blocks are retained but not rendered, so switching the flag back restores them.

### 4.2 `ContentBlocksBuilder` (`app/Filament/Support/ContentBlocksBuilder.php`)

```php
public static function make(string $statePath): \Filament\Forms\Components\Builder
{
    return Builder::make($statePath)
        ->label(__('cms.blocks.label'))
        ->blocks(array_map(fn (BlockType $t) => $t->filamentBlock(), BlockType::cases()))
        ->collapsible()->cloneable()->reorderableWithButtons()
        ->maxItems(config('cms.blocks.max_per_page'))
        ->addActionLabel(__('cms.blocks.add'));
}
```

`BlockType::filamentBlock()` returns `Block::make($this->value)->label(...)->icon(...)->schema([...])`. Block `data` keys and rules (the same rules are returned by `BlockType::rules()` and enforced server-side, §4.4):

| Block | `data` key | Component | Rules |
|---|---|---|---|
| `hero` | `heading` | `TextInput` | `required\|string\|max:150` |
| | `subheading` | `TextInput` | `nullable\|string\|max:255` |
| | `image_id` | media `Select` (image type) | `nullable\|integer\|exists:media,id` (non-trashed) |
| | `button_label` | `TextInput` | `nullable\|string\|max:60\|required_with:button_url` |
| | `button_url` | `TextInput` | `nullable\|max:2048` + `SafeLink` |
| | `alignment` | `Select` | `required\|in:left,center` (default `center`) |
| `rich_text` | `body` | `RichEditor` | `required\|string\|max:200000`; purified |
| `media_embed` | `source` | `Radio` | `required\|in:media,url` |
| | `media_id` | media `Select` (visible when `source=media`) | `required_if:source,media\|nullable\|integer\|exists:media,id` |
| | `url` | `TextInput` (visible when `source=url`) | `required_if:source,url\|nullable\|url:https\|max:2048` |
| | `caption` | `TextInput` | `nullable\|string\|max:255` |
| `call_to_action` | `heading` | `TextInput` | `required\|string\|max:150` |
| | `text` | `Textarea` | `nullable\|string\|max:500` |
| | `button_label` | `TextInput` | `required\|string\|max:60` |
| | `button_url` | `TextInput` | `required\|max:2048` + `SafeLink` |
| | `style` | `Select` | `required\|in:primary,secondary` |
| `content_listing` | `content_type_id` | `Select` over `ContentType` | `required\|exists:content_types,id` |
| | `tag_id` | `Select` over `Tag` | `nullable\|exists:tags,id` |
| | `limit` | numeric `TextInput` (default 6) | `required\|integer\|min:1\|max:{cms.blocks.listing_max_items}` |
| | `order` | `Select` | `required\|in:newest,position,title` |
| | `show_excerpt` | `Toggle` | `boolean` |

### 4.3 Stored format

`content_translations.content_blocks` is a JSON list in display order, normalised with `array_values` (Filament's UUID-keyed builder state is never stored):

```json
[
  { "type": "hero", "data": { "heading": "Welcome", "alignment": "center", "image_id": 12 } },
  { "type": "rich_text", "data": { "body": "<p>Hello</p>" } }
]
```

### 4.4 `SaveContentBlocks` (`app/Actions/Content/SaveContentBlocks.php`)

Called by `SaveContentTranslation` (spec 01 §4.2) per locale. `handle(ContentTranslation $translation, ?array $blocks): ?array`:

1. `! $translation->content->type->has_blocks` → return the stored blocks unchanged.
2. `null`/empty → store `null`.
3. Normalise to a list; more than `cms.blocks.max_per_page` items → `ValidationException`.
4. Each item: `type` must be a `BlockType` case (unknown type → `ValidationException`, so stale or forged types cannot be saved); validate `data` against `BlockType::rules()`; discard keys not in the block schema.
5. Sanitise: Purify `cms_richtext` on `rich_text.body`; plain strings trimmed; URLs checked by `SafeLink` (`javascript:`/`data:` rejected).
6. `$translation->content_blocks = array_values($clean)`, saved in the caller's transaction.

### 4.5 Rendering

Anonymous components `resources/views/components/blocks/{hero,rich_text,media_embed,call_to_action,content_listing}.blade.php`, each `@props(['data'])`.

`App\View\Components\ContentBlocks` (`<x-content-blocks :translation="$translation" />`, placed in a theme layout after the structured fields):

1. Renders nothing when `has_blocks` is false or `content_blocks` is empty.
2. Iterates in order. For each item: `BlockType::tryFrom($block['type'])`; unknown type, malformed item or missing view (`view()->exists('components.blocks.'.$type)`) → **skipped** with `Log::warning('Unknown content block', ['type' => …, 'translation_id' => …])`; never an exception (spec 00 §3.3).
3. `ContentBlockResolver` pre-resolves query data: media ids → `Media` (hero image, embed); `content_listing` → items through `Content::publishedIn($locale)` + `ContentTranslation::published()` filtered by `content_type_id`/`tag_id`, ordered by `newest` (translation `published_at` desc), `position` or `title`, limited by `limit`, exposed as `$data['items']` (title, URL from `path`, optional `meta_description` excerpt). A missing translation in the current locale falls back to the default-locale translation if published, else the item is omitted. One query per block, eager loaded.
4. Emits `<x-dynamic-component :component="'blocks.'.$type" :data="$data" />`.

Output rules (XSS): scalars printed with `{{ }}`; only `rich_text.body` is printed raw (`{!! !!}`) because it was purified on save; `button_url`/`url` are re-checked with `SafeLink` at render (otherwise the button is omitted); `media_embed` with `source = url` renders an `<iframe>` **only** when the host is in `config('cms.embed_hosts')` (otherwise a plain link), after normalising YouTube `watch?v=`/`youtu.be` to `/embed/{id}` and Vimeo to `player.vimeo.com/video/{id}`, with `loading="lazy"`, `referrerpolicy="strict-origin-when-cross-origin"`, `sandbox="allow-scripts allow-same-origin allow-presentation"`.

`Media::publicUrl(?string $size = null): ?string` (external URL or `media` disk URL) is the only media accessor Phase 3 uses; if Phase 5 has not landed, Phase 3 ships the minimal version without resizing. Styling is Tailwind utilities only; no block requires Alpine.

---

## 5. Business Rules, Edge Cases & Seeders

### 5.1 Business rules

1. **Server-side authority:** definitions, rules and required flags come from the DB; Filament validation is UX.
2. **Scope integrity:** a field is either translatable (translation JSON) or neutral (parent JSON); locked while assigned.
3. **Handles:** immutable, unique, `^[a-z][a-z0-9_]*$`, not reserved, not an active locale code.
4. **Assignments:** unique per `(field, owner_type, owner_id)`; `user` owner id `NULL`; `site` owner id `1`; positions contiguous 1..n per owner after every change.
5. **Empty values** are removed from JSON, never stored as `null` or `""`.
6. **Deleting a field (`DeleteField`):** blocked with `FieldInUseException` while any assignment exists ("remove its assignments first"); with none it is deleted and previously stored values become inert orphans.
7. **Option lists** used by a field cannot be deleted; list item `value` is immutable.
8. **Output:** only purified richtext and rendered block HTML are printed raw.
9. **Authorization:** structure screens and Actions = `manage-structure`; filling values = whatever the host resource requires (Editors included).

### 5.2 Edge cases

- A `list` option removed later: the stored value fails validation on the record's next save for that field only; rendering shows it only if still a known option.
- Assigning a `required` field to an owner whose records lack a value: existing rows are untouched; the requirement applies on their next save.
- Unassigning keeps values; re-assigning the same field revives them.
- A translatable field for a locale with no translation row is skipped (callers create the translation first).
- Soft-deleted media referenced by a `media` field or block: new saves are rejected; render omits the media and the page still renders.
- Concurrent reorder: last write wins; renumbering is transactional and idempotent.
- `has_blocks` toggled off and on: blocks preserved (§4.1). Blocks never fall back across locales; each translation owns its blocks.
- Adding a handle to `cms.reserved_field_handles` later does not break existing fields; only new handles are checked.

### 5.3 Seeders

- `FieldSeeder` (spec 01 §4.4) assigns via `updateOrCreate` with positions: `body` = 1, `description` = 2 on each content type; `copyright` = 1 on `site` (required).
- New `OptionListSeeder` (idempotent on `handle`, runs after `MediaTypeSeeder`, before `FieldSeeder`): demo list `link_style` with items `primary`, `secondary` (labels `en`). Registered in `DatabaseSeeder` order.
- `DemoContentSeeder`'s block page includes one `hero`, one `rich_text` and one `call_to_action` block.
- Factories: `OptionListItemFactory`; `FieldFactory` states `text()`, `textarea()`, `richtext()`, `list(OptionList)`, `media()`, `directory()`, `neutral()`, `translatable()`; `FieldAssignmentFactory` states `required()`, `forOwner(Model|string, ?int)`.

---

## 6. Acceptance Criteria (Pest feature tests)

Files: `tests/Feature/Fields/{FieldResource,OptionListResource,FieldAssignments,CustomFieldValidation,CustomFieldStorage,CustomFieldFallback,RichtextSanitisation}Test.php`, `tests/Feature/Blocks/{ContentBlocksBuilder,ContentBlockRendering}Test.php`. Filament pages via `Livewire::test()`; models via factories only; Admin/Editor via `UserFactory::admin()`/`editor()`.

### 6.1 Field CRUD & access
1. **Create** — Given an Admin, When creating a `text` field with handle `subtitle_alt`, labels `en` and `fr`, `translatable = true`, Then a `fields` row exists, `getTranslation('label','fr')` returns the French label, and the table lists it with `assignments_count` 0.
2. **Handle validation** — Given an Admin, When creating handles `Body`, `1abc`, `my-field`, `title` (reserved), `fr` (active locale code) or an existing handle, Then each fails validation and no row is created.
3. **Handle immutable** — Given an existing field, When editing, Then `handle` is disabled and a crafted payload changing it leaves the stored handle unchanged.
4. **Locked attributes** — Given a field with one assignment, When an edit payload changes `type`, `translatable`, `multiple` or `option_list_id`, Then those values are unchanged while `label` and `rules` update; Given an unassigned field, Then all of them can change.
5. **Type-dependent form** — Given `type = list`, Then `option_list_id` is required; Given another type, Then `multiple` is stored `false` and `option_list_id` `null` even if posted.
6. **Rules definition** — Given `rules.data_type` on a `textarea`, or `exact` together with `min`, or `min > max`, Then validation fails; Given all rule inputs empty, Then `rules` is stored `NULL`.
7. **Delete** — Given a field with an assignment, When deleted, Then `FieldInUseException` is shown and the row remains; Given none, Then it is deleted and stored JSON values for that handle are untouched.
8. **Access** — Given an Editor, When requesting the Fields, Value lists, Site fields and User fields pages or invoking an Action directly, Then 403/`AuthorizationException`, nothing changes and none appears in navigation; Given an Admin, Then 200.

### 6.2 Option lists
9. **Create with sorted items** — Given an Admin, When saving list `link_style` with items `b`, `a`, `c` in that visual order, Then `position` is 1, 2, 3 in that order and `items` returns `b, a, c`.
10. **Reorder** — Given items at positions 1..3, When the repeater order becomes `c, b, a`, Then positions are 1, 2, 3 for `c, b, a` with no NULLs or duplicates.
11. **Item value rules** — Given a duplicate `value` within one list, an invalid character, or a changed `value` on an existing item, Then validation fails or the value is unchanged; the same `value` in another list is allowed.
12. **In use** — Given a list referenced by a field, When deleted, Then `OptionListInUseException` and the list remains; Given an unused list, Then it and its items are deleted.

### 6.3 Assignments (all four owners)
13. **Assign** — Given an Admin and a content type, media type, the site and users scope, When assigning a field to each, Then rows exist with `owner_type` `content_type`, `media_type`, `site` (`owner_id` 1) and `user` (`owner_id` NULL), positions 1.
14. **No duplicates** — Given an existing `(field, user, NULL)` assignment, When assigned again, Then no second row exists (`updateOrCreate`) and `required` is updated.
15. **Required toggle** — Given an assignment, When toggled, Then `field_assignments.required` flips and the field's `translatable`/`rules` are unchanged.
16. **Reorder** — Given assignments at positions 3, 1, 1, 0, When reordered with an ordered id list, Then positions become exactly 1..n in that order for that owner only.
17. **Foreign ids ignored** — Given ids of another owner in the ordered list, Then those rows are untouched.
18. **Unassign** — Given an assignment with stored values on records, When removed, Then positions renumber, stored `fields` JSON still holds the values, and `customFields()` no longer returns them.
19. **Owner validation** — Given a non-existent content type id, `site` with id 2, `user` with an id, or an unmapped owner type, Then the Action fails; `ClassMorphViolationException` still applies to unmapped models.

### 6.4 Schema builder
20. **Type mapping** — Given six fields (one of each `FieldType`, plus a `multiple` list), When `CustomFieldSchemaBuilder::neutral()/translatable()` runs, Then components are `TextInput`, `Textarea`, `RichEditor`, `Radio`, `CheckboxList`, `Select` (media), `Select` (directory) respectively, labelled, in `position` order, with `required()` matching the assignment.
21. **Split by scope** — Given `body` (translatable) and `copyright` (neutral), Then `neutral()` returns only `copyright`, `translatable(…,'fr',…)` only `body`, with state path `translations.fr.fields.body`; no assignments → empty array.
22. **Owner isolation** — Given a field assigned only to `blog`, Then the `static_page` schema does not contain it.

### 6.5 JSON rule validation (via `SaveCustomFieldValues`)
23. **Required** — Given an assignment `required = true`, When the value is `''`, `null`, whitespace or `[]`, Then `ValidationException`; `'0'` passes for `text`.
24. **Per-assignment required** — Given `description` required on `static_page` but optional on `blog_entry`, Then an empty value fails only for the former.
25. **Data types** — Given `text` fields with each `FieldDataType`, Then a valid and an invalid sample behave as the §3.8 table (dataset-driven): e.g. `email` accepts `a@b.co`, rejects `a@`; `natural_no_zero` rejects `0`; `alpha_num_spaces` accepts `Ab 1_-` and rejects `a!`; `url` rejects `javascript:alert(1)`; `language` accepts an active locale and rejects an inactive one.
26. **Length** — Given `rules = {"min":3,"max":5}`, Then `ab` and `abcdef` fail and `abc` passes; Given `{"exact":4}`, Then `abc` and `abcde` fail and `abcd` passes; multibyte `éééé` has length 4; the legacy `exact_length[alpha]` outcome never occurs.
27. **List** — Given a single `list` field, Then a value outside the list fails; Given `multiple`, Then `['a','b']` passes, `['a','zz']` fails and the stored value is a JSON array, not `a|b`.
28. **Media and directory** — Given a `media` field, Then a missing or soft-deleted media id fails and an existing id is stored as an integer; Given `directory`, Then `../x` fails, `/` stores `null`, a known directory passes.
29. **Tamper resistance** — Given a payload that supplies its own `required = false`, `rules = []` or a handle under the wrong scope, Then definitions from the DB win and the scope error is raised; unassigned handles are dropped and not stored.
30. **Atomic** — Given one valid and one invalid value in the same call, Then `ValidationException` and nothing is written to any JSON column.

### 6.6 Translatable vs. neutral JSON splitting
31. **Content** — Given a `static_page` with `body` (translatable) and `copyright` (neutral), When saving `copyright = "ACME"`, `body.en = "<p>Hi</p>"`, `body.fr = "<p>Salut</p>"`, Then `contents.fields` equals `{"copyright":"ACME"}`, `content_translations.fields` for `en` equals `{"body":"<p>Hi</p>"}`, for `fr` `{"body":"<p>Salut</p>"}`, and no `field_values` table exists.
32. **Merge** — Given existing `fields` with an orphan key, When saving, Then the orphan key remains and untouched assigned keys keep their values.
33. **Empty deletes key** — Given a stored value, When saved empty on an optional field, Then the key is absent (not `null`, not `""`).
34. **Missing translation row** — Given a locale without a translation row, Then its values are skipped without error and nothing is created.
35. **Site** — Given the site owner with `copyright` (translatable, required), When saving only the default locale, Then `site_settings.fields.copyright.en` is stored and passes; omitting the default locale fails; a non-default locale is optional.
36. **Media and users** — Given the same field on a media type and on users, Then media splits across `media.fields` / `media_translations.fields` and users store a flat `users.fields.{handle}` regardless of `translatable`.

### 6.7 Locale fallback (`HasCustomFields`)
37. **Requested locale wins** — Given `description` `en = "Hello"`, `fr = "Bonjour"`, Then `customValue('description','fr')` is `Bonjour`.
38. **Fallback to default** — Given only `en` set, Then `customValue('description','fr')` returns the `en` value; given `fr = ""` or whitespace, Then it also falls back.
39. **Falsy values are values** — Given `fr = "0"`, Then `"0"` is returned, not the fallback.
40. **Neutral ignores locale** — Given `copyright` neutral, Then every locale returns the same value.
41. **Nothing set / unassigned** — Given no value anywhere, Then `null`; given a value stored for an unassigned handle, Then `customValue()` returns `null` and `customFields()` omits it.
42. **Site fallback and queries** — Given `SiteSettings::get()->customValue('copyright','fr')` with only `en` set, Then the `en` value; for a loaded `Content`, `customFields()` issues at most one translations query in total (query-log assertion).
43. **Option removed** — Given a stored `list` value no longer in the list, Then it is not exposed.

### 6.8 Richtext sanitisation (purify)
44. **Script removed** — Given a `richtext` value `<p>Hi</p><script>alert(1)</script>`, When saved, Then the stored value contains `<p>Hi</p>` and no `<script>`.
45. **Attributes and URLs** — Given `<a href="javascript:alert(1)" onclick="x()">x</a>` and `<img src=x onerror=alert(1)>`, Then the stored output has no `javascript:`, `onclick` or `onerror`; an `https://` link survives with `rel="noopener noreferrer"`.
46. **Plain fields untouched** — Given a `text` value `<b>x</b>`, Then it is stored verbatim and rendered escaped (`&lt;b&gt;`) by Blade.
47. **Block richtext** — Given a `rich_text` block body with `<script>`, When saved through `SaveContentBlocks`, Then the stored `data.body` has no `<script>`.
48. **Raw output only after purify** — Given stored sanitised HTML, When the page renders, Then it is output unescaped; given a hand-inserted unsanitised value in a plain `text` field, Then it is output escaped.

### 6.9 Component blocks
49. **Builder visibility** — Given a content type with `has_blocks = true`, Then the edit form contains the `content_blocks` Builder with exactly the five block types; Given `has_blocks = false`, Then it is absent and a posted `content_blocks` is ignored.
50. **Save format** — Given Filament's UUID-keyed state with a `hero` then a `rich_text` block, When saved, Then `content_translations.content_blocks` is a list in that order with `type`/`data` only.
51. **Validation** — Given a `hero` without `heading`, a `button_label` without `button_url`, `button_url = "javascript:alert(1)"`, `alignment = "right"`, a `media_embed` with `source = url` and an `http://` URL, an unknown block type, an unknown `image_id`, a `content_listing` with `limit = 0` or above the configured max, or more than 50 blocks, Then `ValidationException` and nothing is stored.
52. **Per-translation blocks** — Given `en` and `fr` translations with different blocks, Then each locale renders its own and never the other's.
53. **Render all types** — Given a published page with one block of each type, When requested, Then the response is 200 and contains the hero heading, the sanitised rich text, the media embed, the call-to-action link and the listing items, in stored order.
54. **Unknown/malformed skipped** — Given a stored block `{"type":"unknown","data":{}}`, a malformed item and a block whose view is missing, When the page renders, Then it responds 200, the valid blocks render, and a warning is logged for each skipped block.
55. **Escaping** — Given a hero `heading = "<script>alert(1)</script>"`, Then the response contains `&lt;script&gt;` and no executable `<script>alert(1)</script>`; a CTA with an unsafe stored `button_url` renders no link.
56. **Embeds** — Given a YouTube `watch?v=ID` URL, Then an iframe with `/embed/ID`, `loading="lazy"` and `sandbox` is rendered; a URL on a host outside `cms.embed_hosts` renders a plain link, never an iframe.
57. **Content listing** — Given a listing for `blog_entry` with `limit = 2` and three published entries, one draft, one scheduled and one expired, Then only published, non-expired entries (newest first, at most 2) appear; a tag filter restricts to tagged entries; an item without a published translation in the current locale uses the published default-locale translation, or is omitted if none.
58. **has_blocks off** — Given blocks stored but `has_blocks = false`, Then no block output is rendered; setting it back to true renders them again.
59. **Hybrid page** — Given a `static_page` with `description`/`body` fields and blocks, Then the structured fields and then the blocks both appear on the page.

### 6.10 Static checks
60. **No EAV** — Given the migrations, Then no `field_values` table or `fieldable_*` column exists; `Relation::morphMap()` is unchanged from spec 01 §2.6.
61. **Seeders** — Given `migrate:fresh --seed` run twice, Then field, assignment, option-list and item counts are unchanged, positions are contiguous per owner, `body`/`description` are assigned to all four content types and `copyright` to the site.
62. **No legacy** — Given the repository, Then no code references `c_metadata`, `s_fields`, `r_fields`, `field_ref_name`, `exact_length[`, or splits stored values on `|`.
