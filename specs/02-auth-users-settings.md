# Spec 02 – Auth, Users, Languages & Site Settings (Phase 2)

Depends on: `specs/00-architecture-and-stack.md`, `specs/01-database-schema.md`.
Sources (read-only): `07-stack-and-decisions.md` (wins on conflict), `03-auth-and-routing.md`, `06-media-and-settings.md` §B–C, `06d`, `06e`, `06g`, `00-MASTER-PLAN.md` Phase 2.
**Out of scope:** legacy password migration (`legacy_password`, SHA1 re-hash), legacy session/cookie mechanics, any ETL, `site_id`/`site_user`/`author` role, content/media/tag resources, custom-field *definition* screens (Phase 3), 2FA, public (non-admin) accounts.

---

## 1. Scope & Resolved Decisions

| # | Topic | Decision | Source |
|---|---|---|---|
| 1 | Auth UI | Filament panel `admin` (`/admin`) provides login, password reset and profile (`->login()->passwordReset()->profile()`). No public login screen, no registration, no email verification. A named `login` route redirects to the Filament login so framework redirects work. | spec 00 §3.2 |
| 2 | Roles | `users.role` cast to `Role` (`Admin`, `Editor`), default `Editor`; no permissions package. | 07 §3 |
| 3 | Panel access | `User implements FilamentUser`; `canAccessPanel()` true only for `Role::Admin` and `Role::Editor`. | spec 00 §3.2 |
| 4 | Gates | `manage-users`, `manage-settings`, `manage-structure` = Admin only, defined in `AppServiceProvider::boot()`. | 07 §3 |
| 5 | Guard rails | Cannot change own role, delete self, or delete/demote the last Admin. Enforced in `UserPolicy` **and** inside Actions, never UI-only (legacy `06e` §2 privilege escalation). | 07 §3 |
| 6 | Password reset | Laravel `Password` broker: email-only lookup, hashed single-use token, 60 min expiry, throttled, identical response for known/unknown emails. Password unchanged until reset completes; plaintext passwords never emailed or displayed. | `06g` §5 |
| 7 | Password rules | `Password::min(12)` (legacy `alpha_dash`/min 8 dropped). | `06g` §4 |
| 8 | Login | Filament login with rate limit per email+IP (5/min); session regenerated on login (Laravel default). Login identifier is `email` (no `username` column, spec 01 §2.3 #02). | `00-MASTER-PLAN` Phase 2 |
| 9 | New users | Admin creates users; no plaintext password; an invitation notification (reset-link broker, 24 h) lets them set one. | `06g` §5 |
| 10 | Languages | Single `languages` table, 2-letter codes, names from `symfony/intl` (never stored). Exactly one default, default must be active; default and in-use languages cannot be deactivated or deleted. | 07 §1, spec 00 §4.1.3 |
| 11 | Site settings | One `site_settings` row edited by a **custom Filament page** (not a Resource, not `spatie/laravel-settings`), read via cached `SiteSettings::get()`. | 07 §4 |
| 12 | Site metadata fields | Custom fields with `owner_type = 'site'`, `owner_id = 1` stored in `site_settings.fields`. User profile fields (`owner_type = 'user'`, `owner_id` null) stored in `users.fields`. | 07 §5, spec 01 |
| 13 | UI language | `users.locale` (nullable) = admin UI locale; allowed: active languages that also have `lang/{code}/cms.php`. Admin strings in `lang/{locale}/cms.php`. | 06 §C |
| 14 | Packages | `filament/filament`, `symfony/intl`, `spatie/laravel-translatable` only. | spec 00 §4.4 |

---

## 2. Database Schema & Eloquent Models

No new tables: this phase uses `users`, `languages`, `site_settings` (spec 01) plus the starter-kit `password_reset_tokens` and `sessions`.

### 2.1 Schema notes (edits to spec 01 migration #02 / base users migration, not a new migration)

- `users.password` is **nullable** (invited users have none until they accept).
- Add `$table->timestamp('invited_at')->nullable();` to `users` (records the last invitation).
- A second password broker `invitations` in `config/auth.php` (`expire` = 1440 minutes) uses the same `password_reset_tokens` table.

### 2.2 `App\Models\User`

```php
class User extends Authenticatable implements FilamentUser
{
    protected $fillable = ['name', 'email', 'password', 'locale', 'timezone', 'fields'];   // `role` NOT fillable

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'invited_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'fields' => 'array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && in_array($this->role, [Role::Admin, Role::Editor], true);
    }

    public function isAdmin(): bool { return $this->role === Role::Admin; }
    public function isLastAdmin(): bool
    {
        return $this->isAdmin() && static::query()->where('role', Role::Admin)->count() === 1;
    }
}
```

`role` is written only by `Users\SaveUser` via `forceFill`.

### 2.3 `Language` and `SiteSettings` additions (on top of spec 01 §2.5)

- `Language`: `scopeActive()`, `scopeDefault()`; `static defaultCode(): string` and `static activeCodes(): array` (cached, flushed on `saved`/`deleted`); `name(?string $inLocale = null)` and `nativeName()` using `Symfony\Component\Intl\Languages::getName()`; `isInUse(): bool` = referenced by `content_translations.locale`, `media_translations.locale`, `users.locale`, or `site_settings.default_locale`.
- `SiteSettings`: `get()` = `Cache::rememberForever('site_settings', fn () => static::query()->firstOrCreate(['id' => 1], static::defaults()))`; `saved`/`deleted` call `Cache::forget('site_settings')`; `static defaults(): array` supplies NOT NULL values (`default_locale`, `image_sizes` as preset objects, spec 01 §4.4); `imagePresets(): array<string, array{mode: string, width: int, height: int|null}>` returns the validated presets; `field(string $handle, ?string $locale = null): mixed` reads `fields` with fallback requested → default locale.

### 2.4 Factories

`UserFactory` states `admin()`, `editor()`, `invited()` (password null, `invited_at` now); `LanguageFactory` states `default()`, `inactive()`; `SiteSettingsFactory` (id 1).

---

## 3. Admin (Filament) & Public (Blade) Flows

### 3.1 Panel provider and authentication

`App\Providers\Filament\AdminPanelProvider`: `id('admin')`, `path('admin')`, `authGuard('web')`, `login(Login::class)`, `passwordReset()`, `profile(EditProfile::class)`, discovery of `app/Filament/Resources` and `app/Filament/Pages`, middleware `SetUserLocale`.

- `App\Filament\Pages\Auth\Login` extends the Filament login: rate limit 5/min per `Str::lower($email).'|'.$ip`; one generic failure message for unknown email and wrong password.
- Password reset uses the default broker; the response is identical for existing and unknown emails.
- `App\Filament\Pages\Auth\EditProfile`: `name`, `email`, `locale` (active languages having a UI translation, nullable), `timezone` (`timezone_identifiers_list()`), password change (`current_password`, `password`, `password_confirmation`) and user-scope custom fields (§3.5). The page saves only the allow-list `name, email, locale, timezone, password, fields`; `role` is never read from the request.
- Guest on `/admin/*` → `/admin/login`. Authenticated user failing `canAccessPanel()` → 403.
- `SetUserLocale` middleware: `app()->setLocale($user->locale ?? config('app.locale'))`; dates are displayed with the user's `timezone` per column, `config('app.timezone')` stays UTC.
- Route `login` (GET) redirects to `filament.admin.auth.login`. No registration or email-verification routes exist.

### 3.2 Authorization (Gates & Policies)

`AppServiceProvider::boot()`:

```php
Gate::define('manage-users', fn (User $user): bool => $user->role === Role::Admin);
Gate::define('manage-settings', fn (User $user): bool => $user->role === Role::Admin);
Gate::define('manage-structure', fn (User $user): bool => $user->role === Role::Admin);
```

`App\Policies\UserPolicy`:

| Ability | Rule |
|---|---|
| `viewAny`, `create`, `deleteAny` | `manage-users` |
| `view`, `update` | `manage-users` or `$user->is($model)` |
| `changeRole(User $user, User $model)` | `manage-users` AND NOT `$user->is($model)` AND NOT `$model->isLastAdmin()` |
| `delete(User $user, User $model)` | `manage-users` AND NOT `$user->is($model)` AND NOT `$model->isLastAdmin()` |
| `restore`, `forceDelete` | `false` (hard delete only via `DeleteUser`) |

`App\Policies\LanguagePolicy`: every ability = `manage-settings`; `delete` additionally false when the language is default or `isInUse()`. `ManageSiteSettings::canAccess()` = `Gate::allows('manage-settings')`. Resources delegate `canViewAny()` etc. to policies; navigation items are hidden **and** routes return 403 for Editors.

### 3.3 `UserResource` (`app/Filament/Resources/UserResource.php`, Admin only)

- Group "Administration", model `User`, pages `ListUsers`, `CreateUser`, `EditUser`.
- **Table:** `name`, `email` (searchable), `role` badge (`Role`), `locale`, status ("Invited" when `invited_at` set and `password` null, else "Active"), `created_at`; `SelectFilter` on `role`; default sort `name`.
- **Form:** `name` (required, max 255); `email` (required, email, unique ignoring record); `role` Select from `Role`, disabled when `! Gate::allows('changeRole', $record)` (and re-checked in the Action); `locale`; `timezone` (default `UTC`); create: no password field, toggle "Send invitation" (default on); edit: optional new password (`Password::min(12)`, confirmed); user custom fields (§3.5).
- **Actions:** Edit; Delete (modal with "Reassign authored content to" Select; hidden unless `delete` policy passes); "Resend invitation" (visible when `password` is null). Bulk delete calls `DeleteUser` per row; blocked rows are reported in a notification, not silently skipped.
- `CreateUser::handleRecordCreation()` and `EditUser::handleRecordUpdate()` call `Users\SaveUser`.



### 3.4 `LanguageResource` (`app/Filament/Resources/LanguageResource.php`, Admin only)

- Group "Administration", model `Language`, pages list/create/edit, `reorderable('position')`, no bulk delete.
- **Table:** `name` (from `symfony/intl` in the admin locale), `native_name` (`Languages::getName($code, $code)`), `code` badge, `is_default` icon, `is_active` toggle (disabled for default/in-use rows with tooltip), `position`.
- **Create:** searchable `Select` `code` listing `Languages::getNames(app()->getLocale())` restricted to codes with an alpha-2 form, minus codes already stored; `is_active` default true. **Edit:** `code` disabled; `is_active`, `position`.
- **`SetDefaultLanguage` action** (Filament table `Action`, label "Make default", `requiresConfirmation()`): visible when `! $record->is_default`; calls `Languages\SetDefaultLanguage`; on `InactiveLanguageException` shows a danger notification and changes nothing.
- **Delete** calls `Languages\DeleteLanguage`; hidden for default/in-use rows; `LanguageInUseException` shown as a notification if reached.

### 3.5 Custom fields on users and site (shared engine)

Phase 2 consumes the shared pieces from spec 00 §3.2 / spec 01 §4.2 (field *definition* screens come in Phase 3):

- `App\Filament\Support\CustomFieldSchema::for(string $ownerType, ?int $ownerId): array` builds Filament components from `FieldAssignment::forOwner()` ordered by `position`; `required` from `field_assignments.required`; rules from `Field::validationRules()`, never from request input. No assignments → no section.
- Storage via `Fields\SaveCustomFieldValues`:
  - `users.fields`: flat `{handle: value}` (translatable flag ignored for users).
  - `site_settings.fields`: non-translatable `{handle: value}`; translatable `{handle: {locale: value}}`. Orphan keys (handle no longer assigned) are retained, never rendered.

### 3.6 `App\Filament\Pages\ManageSiteSettings` (custom Settings page, Admin only)

`extends Filament\Pages\Page implements HasForms`, slug `site-settings`, group "Administration", view `filament.pages.manage-site-settings`; `canAccess()` and `mount()` enforce `manage-settings` (`abort_unless(..., 403)`); form filled from `SiteSettings::get()`. No create/delete UI (single row).

| Tab | Field | Component | Validation |
|---|---|---|---|
| General | `title`, `subtitle`, `keywords` | per-active-language inputs | `title` required for default locale, max 255; `subtitle` max 255; `keywords` max 500 |
| General | `theme` | Select of `resources/views/themes/*` dirs | required, must exist |
| General | `timezone` | Select `timezone_identifiers_list()` | required, `timezone` |
| General | `default_locale` | Select of active languages | required, exists in active `languages` |
| Content | `home_content_id` | searchable Select of top-level, non-trashed contents; empty = auto home | nullable, exists |
| Content | `default_content_type_id` | Select of `ContentType` | nullable, exists |
| Content | `posts_per_page`, `thumbs_per_page` | numeric | required, integer, min 1, max 100 / 200 |
| Media | `image_sizes` (preset objects `{mode, width, height}`; seeded `thumb` crop 120×120, `small` scale 255, `medium` scale 480, `large` scale 795) | `Repeater`/`KeyValue` preset editor (UI specified in spec 05 §3.1) | §4.1 `image_sizes` rules; `thumb`/`small`/`medium`/`large` required and not removable; saving a changed value flushes the derivative cache |
| People | `webmaster_id`, `editor_id` | Select of users | nullable, exists |
| Site metadata | custom fields | `CustomFieldSchema::for('site', 1)` | per assignment |

Save calls `Settings\UpdateSiteSettings`, then a success notification; the form is refilled from the fresh row. Validation lives in the form (no Form Request).

### 3.7 Public (Blade)

No new public pages. Public code reads `SiteSettings::get()` (theme, paging, default locale) and `Language::activeCodes()` for locale routing and the language switcher (spec 00 §3.3).

---


## 4. Business Rules, Actions & Seeders

### 4.1 Validation rule mapping

| Input | Rule |
|---|---|
| `users.name` | `required\|string\|max:255` |
| `users.email` | `required\|email:rfc\|max:255\|unique:users,email,{id}`; lowercased before save |
| `users.password` | nullable on invite; otherwise `Password::min(12)->letters()->numbers()`, `confirmed` |
| `users.role` | `required`, `Rule::enum(Role::class)` |
| `users.locale` | `nullable\|size:2\|exists:languages,code` and `lang/{code}/cms.php` exists |
| `users.timezone` | `required\|timezone` |
| profile `current_password` | `current_password`, only when changing the password |
| `languages.code` | spec 01 §4.1 |
| `site_settings.*` | table in §3.6 + spec 01 §4.1 |
| `site_settings.image_sizes` | `required\|array\|min:4\|max:20`; keys: `regex:/^[a-z][a-z0-9_]{0,29}$/`, unique, must include `thumb`, `small`, `medium`, `large` |
| `site_settings.image_sizes.*.mode` | `required\|in:scale,crop` |
| `site_settings.image_sizes.*.width` | `required\|integer\|min:16\|max:4096` |
| `site_settings.image_sizes.*.height` | `scale`: must be `null` (stored `null`, input ignored); `crop`: `required\|integer\|min:16\|max:4096` |

### 4.2 Action classes (`app/Actions/<Domain>/<Verb><Noun>.php`, one public `handle()`)

| Action | Behaviour |
|---|---|
| `Users\SaveUser` | `handle(User $actor, ?User $user, array $data): User`. Create with null password sets `invited_at` and, when requested, calls `SendUserInvitation`. Update: a role change requires `Gate::forUser($actor)->allows('changeRole', $user)` else `AuthorizationException`; `role` written via `forceFill`. In `DB::transaction` with `lockForUpdate()` on Admin rows when the role changes. Custom fields saved through `Fields\SaveCustomFieldValues`. |
| `Users\DeleteUser` | `handle(User $actor, User $user, ?User $reassignTo = null): void`. `AuthorizationException` unless the `delete` policy passes. If the user authored `contents` and `$reassignTo` is null → `UserHasContentException`; otherwise reassigns `contents.user_id` (`webmaster_id`/`editor_id`/`media.uploaded_by` are `nullOnDelete`), then deletes. Transaction + `lockForUpdate()` on Admin rows. |
| `Users\SendUserInvitation` | Token on the `invitations` broker (24 h), queued `UserInvitation` notification, sets `invited_at`. Refuses when the user already has a password. |
| `Languages\SetDefaultLanguage` | Transaction: `InactiveLanguageException` when `! is_active`; clear all `is_default`, set the target; update `site_settings.default_locale`; flush caches. Idempotent. |
| `Languages\SaveLanguage` | Create/update; the first language ever created becomes default; deactivating a default or in-use language throws `LanguageInUseException`. |
| `Languages\DeleteLanguage` | `LanguageInUseException` when default or `isInUse()`; otherwise delete and renumber `position`. |
| `Settings\UpdateSiteSettings` | `handle(array $data): SiteSettings`. Writes columns, translatable attributes via `setTranslations`, merges `fields` (orphans retained); a changed `default_locale` goes through `SetDefaultLanguage` (never written directly). One transaction; the model `saved` hook flushes the cache. |

Exceptions live in `App\Exceptions\` and extend `DomainException`; Filament shows their messages as notifications.

### 4.3 Edge cases

- **Last admin:** counted inside the locked transaction; with two Admins one can be demoted/deleted by the *other*, never by themselves.
- **Self actions:** an Admin cannot change their own role or delete themselves even if other Admins exist; they may edit name, email, password, locale, timezone via the profile.
- **Role tampering:** a crafted `role` key in the profile or edit payload is ignored/rejected server-side.
- **Invited user:** cannot log in until the password is set; expired invitation → "Resend invitation".
- **Throttling:** the 6th attempt within a minute for the same email+IP is refused without checking credentials.
- **Reset:** unknown email gives the same status text and sends nothing; tokens are single-use; completing a reset rotates `remember_token`.
- **Languages:** the only language cannot be deleted/deactivated (it is the default); an inactive language cannot be default; a language used as any user's `locale` is in use.
- **Default switch:** stored `path` values are unchanged; the former default gains a `/xx` prefix and the new default loses it.
- **Site settings:** a trashed `home_content_id` is treated as unset by the public resolver; direct `SiteSettings::query()->update()` bypasses cache flushing, so save through the model or `UpdateSiteSettings`; `SiteSettings::get()` never creates a second row.

### 4.4 Seeders (idempotent; extend spec 01 §4.4)

| Seeder | Change in this phase |
|---|---|
| `LanguageSeeder` | ensures exactly one default via `SetDefaultLanguage` |
| `SiteSettingsSeeder` | creates the row from `SiteSettings::defaults()` only when missing; never overwrites admin-edited values |
| `AdminUserSeeder` | contract unchanged (skip if an Admin exists; throw in production when `ADMIN_PASSWORD` unset); sets `role = Admin` via `forceFill`, `email_verified_at = now()`, `locale` = default language |
| `ContentTypeSeeder` | `has_blocks = true` for `static_page` only (spec 01 §4.4) |

`lang/en/cms.php` ships keys for navigation groups, Users/Languages/Settings labels, notifications and exception messages.

---


## 5. Acceptance Criteria (Pest feature tests)

Files: `tests/Feature/Auth/*`, `tests/Feature/Authorization/*`, `tests/Feature/Admin/{UserResource,LanguageResource,SiteSettingsPage}Test.php`. Filament pages via `Livewire::test()`; models via factories only.

### 5.1 Authentication & panel access
1. **Login** — Given an Admin with a valid password, When they submit the Filament login form, Then they are redirected to `/admin`, `auth()->check()` is true and the session id has changed.
2. **Invalid login** — Given an unknown email or a wrong password, When submitted, Then the user stays a guest and sees the same generic failure message in both cases.
3. **Throttle** — Given 5 failed attempts for one email+IP within a minute, When a 6th is submitted with correct credentials, Then login is refused with the throttle message.
4. **Panel access** — Given an Admin and an Editor, When each requests `/admin`, Then both get 200; Given a guest, Then redirect to `/admin/login`.
5. **`canAccessPanel()`** — Given each `Role`, Then it is true for `Admin` and `Editor` on panel `admin` and false for any other panel id; Given a user with no valid role, Then 403 on `/admin`.
6. **Password reset** — Given an existing email, When a reset is requested, Then a reset notification is sent and the password is unchanged until the token is used; When the token is used with a valid password, Then login works with it and the token cannot be reused.
7. **Reset privacy** — Given an unknown email, When a reset is requested, Then the status message equals the known-email message and no notification is sent.
8. **Expired token** — Given a reset token older than 60 minutes, When used, Then it is rejected.
9. **Password policy** — Given a new password shorter than 12 characters, When resetting or saving a profile, Then validation fails.
10. **Profile** — Given an Editor, When they update `name`, `locale`, `timezone`, Then values persist; When they change the password with a wrong `current_password`, Then validation fails; When the payload includes `role = admin`, Then the role remains `Editor`.
11. **Invitation** — Given an Admin creating a user without a password, Then the user has `invited_at` set, a null password and a queued invitation notification, and cannot log in; When the invitation link is completed with a valid password, Then they can log in.
12. **Logout** — Given a logged-in user, When they log out, Then `/admin` redirects to the login page.

### 5.2 Gates & role guards
13. **Gates** — Given an Admin, Then `manage-users`, `manage-settings` and `manage-structure` are all allowed; Given an Editor, Then all three are denied.
14. **Resource guards** — Given an Editor, When requesting the Users, Languages and Site settings admin URLs, Then each returns 403 and none appears in navigation; Given an Admin, Then each returns 200.
15. **Editor access** — Given an Editor, When opening the dashboard and their profile, Then both return 200.
16. **UserPolicy matrix** — Given Admins A and B and Editor E, Then A can `viewAny`, `create`, `update(E)`, `changeRole(E)`, `delete(E)`, `delete(B)`; A cannot `delete(A)` or `changeRole(A)`; E cannot `viewAny`, `create`, `delete(E)` or `update(A)`, but can `view(E)` and `update(E)`.

### 5.3 Last-admin protection
17. **Delete last admin** — Given exactly one Admin, When anyone deletes them through `DeleteUser` or the Filament action, Then it is rejected and the user still exists.
18. **Demote last admin** — Given exactly one Admin, When `SaveUser` sets their role to Editor, Then an authorization error is raised and the role is unchanged.
19. **Self role change** — Given two Admins, When A sets their own role to Editor, Then it is rejected; When A demotes B, Then it succeeds and exactly one Admin remains.
20. **Self deletion** — Given two Admins, When A deletes A, Then it is rejected; When A deletes B, Then it succeeds.
21. **Server-side guard** — Given a crafted Livewire payload setting `role` on the actor's own edit form, Then the stored role is unchanged.
22. **Bulk delete** — Given a selection containing the last Admin and an Editor, Then the Editor is deleted, the Admin remains and a notification reports the blocked row.
23. **Authored content** — Given a user who authored content, When deleted without a reassign target, Then `UserHasContentException` is thrown; with a target, Then contents move to it and the user is deleted.
24. **Sequential demotions** — Given two Admins, When each is demoted by the other in two consecutive `SaveUser` calls, Then the second is rejected because only one Admin remains.


### 5.4 Languages
25. **Create** — Given an Admin, When creating `fr` from the select, Then a row exists with `is_active = true`, `is_default = false`; a duplicate, a non-2-letter code or an unknown code fails validation.
26. **Intl names** — Given languages `en` and `fr`, When listing in locale `en`, Then names show "English" and "French" and native names "English" and "français"; no name column exists in the database.
27. **Set default** — Given `en` default and `fr` active, When `SetDefaultLanguage` runs on `fr`, Then exactly one default row exists (`fr`), `site_settings.default_locale` is `fr` and cached values reflect it.
28. **Default must be active** — Given an inactive `de`, When `SetDefaultLanguage` runs on it, Then `InactiveLanguageException` is thrown and the default is unchanged.
29. **Default protected** — Given the default language, When deactivating or deleting it, Then both are rejected.
30. **In-use language** — Given `fr` has a `content_translations` row or a user with `locale = fr`, When deactivating or deleting `fr`, Then `LanguageInUseException`; Given an unused `de`, Then deactivate and delete both succeed.
31. **Action visibility** — Given the default row, Then "Make default" is hidden; Given another active language, Then it is visible and works.
32. **Order** — Given a reorder, Then `position` is updated and `Language::active()->orderBy('position')` reflects it.
33. **Switching** — Given default `en` and active `fr`, When the default becomes `fr`, Then `Language::defaultCode()` is `fr` and `Language::activeCodes()` is refreshed (caches flushed).
34. **Admin locale** — Given a user with `locale = fr` and `lang/fr/cms.php` present, When they load the admin, Then `app()->getLocale()` is `fr`; Given a locale without a UI translation, Then it falls back to the app locale and the profile select does not offer it.

### 5.5 Site settings & cache
35. **Single row** — Given seeded data, Then `SiteSettings::count() === 1` and `SiteSettings::get()` never creates another row.
36. **Cached** — Given `SiteSettings::get()` called twice, Then the second call runs zero queries; When settings are saved through the page, Then the `site_settings` cache key is forgotten and the next `get()` returns the new values.
37. **Access** — Given an Editor, When opening the settings page or invoking `save`, Then 403 and nothing changes; Given an Admin, Then 200.
38. **Update** — Given an Admin, When submitting valid values (theme `default`, timezone `America/Toronto`, `posts_per_page` 20, image sizes, titles for `en` and `fr`), Then they persist, including `getTranslation('title', 'fr')`.
39. **Validation** — Given `posts_per_page = 0`, `image_sizes.thumb.width = 5`, a `crop` preset without `height`, a `scale` preset with a `mode` outside `scale|crop`, a missing `large` preset, an unknown theme, an invalid timezone, an inactive `default_locale` or a missing default-locale title, Then validation fails and the row is unchanged.
40. **Default locale via action** — Given the page submits a different active `default_locale`, Then `languages.is_default` moves accordingly and exactly one default remains.
41. **Site metadata fields** — Given `copyright` assigned to the site, When a value is saved on the settings page, Then it is stored in `site_settings.fields` (nested by locale when translatable), `SiteSettings::get()->field('copyright')` returns it with fallback to the default locale, and no `field_values` table exists; Given a required assignment left empty, Then validation fails.
42. **Orphan values** — Given `fields` holding a handle no longer assigned, When the page is saved, Then the orphan value is retained and not rendered.
43. **Home page** — Given `home_content_id` set, When that content is soft-deleted, Then the settings form shows the field empty and public resolution treats the home as absent.
44. **Seeders** — Given the seeders run twice with a settings edit in between, Then the edit is preserved and row counts are unchanged; Then only `static_page` has `has_blocks = true`.
45. **Profile custom fields** — Given a field assigned to `user` (null `owner_id`), When an Admin sets its value on a user, Then it is validated per the assignment and stored in `users.fields`.

### 5.6 Static checks
46. **Gates & morph map** — Given the booted app, Then the three gates are defined and `Relation::requiresMorphMap()` is still true.
47. **No legacy** — Given the repository, Then nothing in this phase references `username` login, `r_sites_users`, `s_users` or a `legacy_password` column.

