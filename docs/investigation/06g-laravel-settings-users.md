# 06g – Suggested Laravel Architecture: Settings, Languages, Users, Password Reset
> **Superseded in part by `07-stack-and-decisions.md`:** no `sites`/`site_user`/`site_id` (single `site_settings` row, no resolver middleware); roles are only `admin` and `editor` in a `users.role` enum, with plain Gates and no `spatie/laravel-permission`, no `author` role; languages follow `06-media-and-settings.md` section B without `site_id`. Password migration and reset sections still apply.

> **No data migration (see `07-stack-and-decisions.md` §9):** legacy content is discarded; any "Data migration", "Migration:", "legacy password migration" or import steps in this file are reference only. Defaults are created by Laravel seeders.



Part of `06-media-and-settings.md`. Proposal derived from `06d` and `06e`; not built or tested.

## 1. Site settings
`sites` table: `id, name, theme, timezone, default_locale, default_content_type_id, home_content_id (nullable FK), home_content_type_id (nullable FK), webmaster_id, editor_id, posts_per_page, thumbs_per_page, image_sizes (json), timestamps`.
- Convert legacy sentinel `0` to `NULL` and add real foreign keys; use an `unsignedBigInteger` for the home type (legacy is a tinyint, max 255).
- Replace `$config['site_id']` with a resolver (domain, config, or `Site::current()` middleware).
- A typed `SiteSettings` DTO (Spatie settings or a JSON column) replaces ad hoc `$this->Site_model->img_size_*` access.
- Settings UI behind a `manage-settings` Gate (legacy has no check).
- Theme: folders under `resources/views/themes/*` with a `theme.json` (title, author, email, website, per-locale description, screenshot) instead of `_theme_info/{CI_Name}.txt`.
- Admin strings move from `language/*/cms_lang.php` to `lang/{locale}/cms.php`.
- Fields not in the legacy screen but worth adding: date format, max upload size.

## 2. Languages
- `languages` table: `code` (PK), `iso_639_3`, `iso_639_1`, `name`, `native_name`, `locale` (BCP-47), `active`; seed from `ISO_639_LANG` (`lang-import.php`).
- Per-site activation through a `site_language` pivot (legacy is global).
- Validation `Rule::exists('languages','code')->where('active', true)`.
- **Block deactivating** the default language, any user's UI language, or a language that has content (or require confirmation plus archive).
- Cache the active list; use one language switcher service for admin and public.
- Add locale fallback (requested -> site default) for titles, fields and labels; legacy has none.
- Replace the search-then-tick two-step UI with one searchable multi-select.

## 3. Users and roles
- `users`: `name`, `username` (UNIQUE), `email` (UNIQUE), `password`, `timezone`, `locale`, timestamps, soft deletes.
- `site_user(site_id, user_id, role)`; roles `admin`, `editor`, `author` (spatie/laravel-permission, or a Gate on `site_user.role`).
- Authorise **server-side** with a `UserPolicy`: a user edits only themselves unless `manage-users`; only admins change roles or create users; media/setup screens need at least `editor`.
- Profile fields use the polymorphic custom-field engine (`fieldable_type='user'`).
- Delete = soft-delete; reassign or keep authored content (`c_content.user_id`), remove the `site_user` row and field values. Legacy only removed site access, and no UI called it.
- Login: throttle by IP+username, regenerate the session, optional 2FA.

## 4. Password migration
- Import the legacy 50-char hash into `legacy_password`. On first successful login verify `$salt = substr($h,0,10); hash_equals($h, $salt.sha1($salt.$plain))`, then store `Hash::make($plain)` and null the legacy column.
- Relax the "letters, digits, `_`, `-`" rule; use `Password::min(12)`.
- Username length: legacy is 20 chars (min 8 in validation); keep the validation, widen the column.

## 5. Create user and forgot password
- Create: a signed invitation / "set your password" notification; **never e-mail a plain password**.
- Forgot password: Laravel `Password::sendResetLink` (hashed single-use token in `password_reset_tokens`, 60-minute expiry, throttled, same response whether or not the account exists). Look up by e-mail only (legacy needs username + e-mail).
- Do not change the password until the user completes the reset (legacy overwrites it immediately).
- Mail through a configured mailer and a queue; never print credentials on the page on failure.

## 6. Legacy -> Laravel map
| Legacy | Laravel |
|---|---|
| `Media::manage/upload/edit/scan/cache` | `Admin\MediaController` (resource), `MediaSyncController`, `MediaCacheController`; services `MediaUploader`, `MediaRegistrar`, `MediaMetadataExtractor`, `ImageConversionService` |
| `File_model` | `Media` model + the services above |
| `Content::attachments` | `Admin\ContentAttachmentController` (attach / detach / reorder) |
| `Setup::site_preferences`, `Setup::languages` | `Admin\SiteSettingsController`, `Admin\LanguageController` |
| `User` controller, `User_model` | `Admin\UserController`, `UserPolicy`, Breeze/Fortify auth |
| `Cms::forgot_password` | Laravel password-reset flow |
| `s_site_prefs` | `sites` |
| `ISO_639_LANG` | `languages` (+ `site_language`) |
| `s_users` + `r_sites_users` | `users` + `site_user` |
| `r_attachments` | `content_media` |
| `c_media` | `media` (+ `media_translations`) |
