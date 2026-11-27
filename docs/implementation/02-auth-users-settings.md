# 02 – Auth, Users, Languages & Site Settings (Phase 2)

Implements `specs/02-auth-users-settings.md` (+ spec 05 §3.1 image presets). Strict TDD; all commands through Lando.

## Slice 0 – Filament install

- `lando composer require filament/filament` → **Filament v5.12**. Namespaces: form inputs in `Filament\Forms\Components\*`; layout/structure (`Section`, `Tabs`, …) and `Schema` in `Filament\Schemas\*`; resource/page `form(Schema $schema): Schema`; table actions in `Filament\Actions\*`.
- `lando php artisan filament:install --panels` → `app/Providers/Filament/AdminPanelProvider.php` (registered in `bootstrap/providers.php`). Panel `admin`, path `/admin`, `->login()->passwordReset()->profile()`.
- `App\Models\User implements FilamentUser`; `canAccessPanel()` is true only for panel id `admin` and `Role::Admin|Editor`.
- `routes/web.php`: named `login` route redirects to `/admin/login`.
- Users migration: `password` nullable (invited users), `invited_at` added to the CMS users migration (edited in place; greenfield, no deployed data).
- Tests: `tests/Feature/Auth/PanelAccessTest.php`.

## Slice A – Authorization & last-admin guardrails

- `AppServiceProvider::boot()` defines gates `manage-users`, `manage-settings`, `manage-structure` (Admin only).
- `app/Policies/UserPolicy.php` (auto-discovered): `changeRole`/`delete` require `manage-users`, not self, not last Admin; `restore`/`forceDelete` false.
- `User::isLastAdmin()`.
- `app/Actions/Users/SaveUser.php` – authorises (`create`/`update`/`changeRole`), locks Admin rows in a transaction, lowercases email, hashes password via cast, sets `invited_at` when no password, writes `role` only through `forceFill`.
- `app/Actions/Users/DeleteUser.php` – authorises `delete` inside the locked transaction, reassigns authored contents or throws `UserHasContentException`.
- `lang/en/cms.php` holds exception messages.
- Tests: `tests/Feature/Authorization/GatesAndPolicyTest.php`, `tests/Feature/Actions/UserActionsTest.php`.


## Slice B – Languages

- `Language` model: `defaultCode()`, `activeCodes()` (cached forever, flushed on `saved`/`deleted` and by `Language::flushCache()`), `nativeName()`, `isInUse()` (content/media translations, `users.locale`, `site_settings.default_locale`). Factory states `default()`, `inactive()`.
- Actions (`app/Actions/Languages`): `SaveLanguage` (validates the code against symfony/intl names, unique, not in `config('cms.reserved_slugs')`; first language becomes default; deactivating a default/in-use language throws `LanguageInUseException`), `SetDefaultLanguage` (active only, single default, syncs `site_settings.default_locale`, flushes caches), `DeleteLanguage` (blocks default/in-use, renumbers `position`).
- Exceptions in `app/Exceptions` (`InactiveLanguageException`, `LanguageInUseException`); messages in `lang/en/cms.php`. `config/cms.php` gained `reserved_slugs`.
- Filament: `app/Filament/Resources/Languages/*`. `LanguageResource` access = `manage-structure`; group "Administration"; reorderable by `position`; "Make default" action; delete hidden for default/in-use rows; active toggle locked for those rows. `LanguagePolicy` (`manage-settings`, spec 02 §3.2) is also in place.
- Tests: `tests/Feature/Actions/LanguageActionsTest.php`, `tests/Feature/Admin/LanguageResourceTest.php`.

## Slice C – Site settings & image presets

- `SiteSettings::defaults()`, `imagePresets()` (validated preset objects) and `field($handle, $locale)` (falls back to the default locale; translatable values stored as `{locale: value}`). `get()` refreshes a newly created row so DB defaults are present.
- `app/Actions/Settings/UpdateSiteSettings.php` validates everything (spec 02 §4.1 + spec 05 §3.1: scale presets store `height = null`, crop requires height, `thumb/small/medium/large` required, unique handles). It converts the Repeater **list** to the keyed object, merges `fields` (orphans retained), routes a changed `default_locale` through `SetDefaultLanguage`, in one transaction.
- **Derivative flush:** when the normalised presets change, `App\Events\ImagePresetsChanged` is dispatched after the transaction. `ClearMediaCache` does not exist until the media engine (spec 05); that phase should register a listener calling `ClearMediaCache::all()`.
- `App\Filament\Pages\ManageSiteSettings` (slug `site-settings`, `manage-settings` checked in `canAccess()`, `mount()` and `save()`), tabs General / Content / Media / People. The Media tab uses a `Repeater` (`handle`, live `mode`, `width`, `height` for crop only); required presets cannot be deleted and their handle is locked. View: `resources/views/filament/pages/manage-site-settings.blade.php`.
- `resources/views/themes/default/` created so the theme select has an option.
- `CustomFieldSchema` (site-metadata fields) belongs to Phase 3 (spec 03) and is not built here; the Action already merges a `fields` payload.
- Tests: `tests/Feature/Actions/UpdateSiteSettingsTest.php`, `tests/Feature/Admin/SiteSettingsPageTest.php`.

## Slice D – User management

- `app/Filament/Resources/Users/*` (`UserResource`, `manage-users`): role badge, locale (active languages with `lang/{code}/cms.php`) and timezone selects, role select disabled when `changeRole` is denied, optional new password on edit (`Password::min(12)->letters()->numbers()`, confirmed), "Send invitation" toggle on create.
- Pages call `SaveUser`, which re-checks the role change server-side, so a tampered Livewire payload cannot change a role.
- Delete is shown only when the `delete` policy passes, with a "Reassign authored content to" select. Bulk delete runs `DeleteUser` per row and sends a warning listing blocked users.
- `App\Actions\Users\SendUserInvitation` + `App\Notifications\UserInvitation` (queued; link is the Filament reset-password URL from the default broker). Spec 02 §2.1 asks for a separate 24 h `invitations` broker; simplified here to the default broker (60 min) – a follow-up.
- Tests: `tests/Feature/Admin/UserResourceTest.php`, invitation cases in `tests/Feature/Actions/UserActionsTest.php`.

## Not done / follow-ups

Custom Filament `Login` (5/min rate limit per email+IP), custom `EditProfile` (locale/timezone/password with `current_password`), `SetUserLocale` middleware, the `invitations` broker, `CustomFieldSchema`, and the spec 02 §4.4 seeder tweaks are not part of this pass. Stock Filament login/profile pages are active.

## Verification

`lando php artisan test` → 157 passed; `lando ./vendor/bin/pint --test` and `lando ./vendor/bin/phpstan analyse` → clean.
