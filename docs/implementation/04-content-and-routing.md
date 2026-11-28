# 04 – Content & Routing (Phase 4)

Implements `specs/04-content-and-routing.md`. Strict TDD (Red -> Green -> Refactor); all commands through Lando.

**Test-running note:** in this Lando setup `lando php artisan test` segfaults (Xdebug, exit 139). Run tests with
`lando ssh -c 'cd /app && XDEBUG_MODE=off vendor/bin/pest --compact'` (same for `pint` and `phpstan`).

## Slice 0 – Frontend dependencies, config & exceptions

- `package.json`: Tailwind CSS 4 (`tailwindcss`, `@tailwindcss/vite`) was present; **`alpinejs` ^3.17 added** with `lando npm install alpinejs` (user-approved). It is wired into `resources/js/app.js` in Slice D.
- `config/cms.php`: `reserved_slugs` gains `livewire`, `login`; new `content` (`max_depth` 8, `recent_limit` 5, `nav_depth` 2) and `nav_cache_ttl` (3600 s).
- Domain exceptions in `app/Exceptions` (extend `DomainException`, optional custom message, default translated from `lang/en/cms.php` → `exceptions.*`): `ParentCycleException`, `InvalidParentTypeException`, `MissingParentTranslationException`, `ReservedSlugException`, `ContentHasChildrenException`, `ContentTypeRuleException`.
- Tests: `tests/Feature/Content/Phase4FoundationTest.php`.

## Slice A – Content types & tags

- **`App\Actions\ContentTypes\SaveContentType`** (`Gate::authorize('manage-structure')`): validates handle (create only, immutable afterwards), default-locale label, `template` (`^content\.[a-z][a-z0-9_]*$`), existing `parent_type_id`. Rules enforced in the Action, not only the form:
  1. `is_index = true` forces `parent_type_id = NULL`.
  2. A type may not be its own ancestor (`ContentTypeRuleException`, walk with a visited set).
  3. When `is_index`/`parent_type_id` change, existing contents must still satisfy the parent rules; otherwise the exception lists the first 10 offending content ids and nothing is saved.
- **`DeleteContentType`**: blocked (`ContentTypeRuleException`) while any content, trashed ones included, uses the type.
- **`App\Actions\Tags\SyncContentTags::handle(Content, array $tags)`**: integers are existing tag ids, strings are slugs (`alpha_dash`, lowercase, ≤100) created on demand with the slug as default-locale name. **`DeleteTag`** detaches then deletes in a transaction and returns the number of affected contents (`TagPolicy::delete`).
- **`App\Policies\TagPolicy`**: Admin and Editor (panel access already excludes others); auto-discovered.
- **Filament** (`app/Filament/Resources/<Plural>/{Pages,Schemas,Tables}`):
  - `ContentTypes\ContentTypeResource` – group "Structure", `canAccess()` = `manage-structure`, hidden from navigation for editors; `getRelations()` returns `FieldAssignmentsRelationManager` (edit page only). The form hides `parent_type_id` while `is_index` is on; `handle` is disabled/not dehydrated on edit. `EditContentType` merges the stored template, routes saves through `SaveContentType` and shows rule violations as notifications; deletes go through `DeleteContentType`.
  - `Tags\TagResource` – group "Content"; `slug` only on create (`alpha_dash`, lowercase, unique), `name` locale tabs (`TranslatedLabelInputs::make('name', 100)`); delete modal shows the number of affected contents (`cms.tags.delete_confirmation`).
- Lang keys: `cms.exceptions.content_type_{cycle,offenders,in_use}`, `cms.tags.delete_confirmation`.
- Tests: `tests/Feature/Content/{ContentTypeActions,TagActions}Test.php`, `tests/Feature/Admin/{ContentTypeResource,TagResource}Test.php`.
- **Verification:** 418 tests pass, Pint clean. Larastan (level 5) reports 87 errors; the same 87 exist on the tree before this phase (checked via `git stash`), none are in Phase 4 files.

## Slice B – Path materialisation, redirects, parent rules & content Actions

- **URL / slug helpers** (`app/Support`): `ContentUrl` is the only URL builder (`path()`, `forTranslation()` – the home content maps to `/` or `/xx`); `ContentSlug` (generate once with `Str::slug($title, '-', $locale)`, forbid `^p\d+$`, `view` and every language code at any depth, `cms.reserved_slugs` only at root, `-2`/`-3` suffix on generated collisions, 700-char cap); `ContentRedirects` (`record()` upserts one row per old path, `forgetLive()` removes rows that now equal a live path).
- **Parent rules** (`app/Rules`): `ContentParentValidator::assert(?Content, ContentType, ?Content $parent, array $locales = [])` re-reads the parent from the DB and throws `InvalidParentTypeException`, `ParentCycleException`, `MissingParentTranslationException` or a `ValidationException` (trashed parent, depth > `cms.content.max_depth` including the content's own subtree). `ContentParentRules` wraps it as a `ValidationRule` for forms.
- **Models:** `Content` gains `scopeRoots()`, `ancestors()` / `descendantIds()` (visited set + depth cap, trashed included), `isDescendantOf()`, `translationFor()`, `urlFor()` and `booted()` hooks that flush the nav cache. `ContentTranslation` gains `url()`, `scopeInLocale()`, `scopeWithLiveContent()` and the same flush hooks. `ContentType::allowedParentQuery()` feeds the parent select. `ContentRedirect::target()` returns the published translation a redirect currently points to.
- **`App\Services\NavTree`** only has `flush()` for now (bumps the `nav.version` key, works without cache tags); the tree builders come in Slice D.
- **Actions** (`app/Actions/Content`):
  - `SaveContent::handle(User, ?Content, array)` – one transaction: authorise via `ContentPolicy`, require the default-locale translation on create, validate the parent, append `position = max+1` among siblings (also after a parent change), save each locale through `SaveContentTranslation`, sync tags, route custom fields through `SaveCustomFieldValues` (neutral + per-locale), then `RebuildContentPaths` when the parent or any path changed. Nav cache flushed after commit.
  - `SaveContentTranslation::handle(Content, string $locale, array)` – validates title/slug/meta/status/dates (`expires_at` after `published_at`), refuses a parent without that locale (`MissingParentTranslationException`), records the old path as a 301 row, calls `SaveContentBlocks` (ignored when `has_blocks` is off). Title edits never change slug/path.
  - `RebuildContentPaths::handle(Content, ?string $locale)` / `preview()` – parents first, one transaction, one redirect row per old path, aborts with `MissingParentTranslationException` naming the locale; `preview()` counts without writing.
  - `ReorderContents::handle(?int $parentId, array $ids)`, `DeleteContent` (`handle` soft delete / `forceDelete` needs `manage-structure`), `RestoreContent`, `ToggleTranslationStatus` (`handle` + bulk `forLocale()` that reports untranslated rows), `DeleteContentTranslation`.
- **`App\Policies\ContentPolicy`**: Admin and Editor; `forceDelete` requires `manage-structure`.
- **Test helpers** (`tests/Pest.php`): `contentFixtures()`, `makeContent()`, `savePage()`.
- Tests: `tests/Feature/Content/{ParentRules,SaveContent,PathMaterialisation,Publishing,ReorderAndDelete}Test.php`.
- **Verification:** 466 tests pass, Pint clean, Larastan unchanged at the 87 pre-existing errors (none in Phase 4 files).
- **Deferred:** `ContentFactory` states (`ofType`, `childOf`, `withTranslation`) are not needed yet because the `makeContent()` test helper covers them; add them if Slice C/D tests want them.
