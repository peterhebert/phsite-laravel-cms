# 06e – User Management

Part of `06-media-and-settings.md`. Source: `controllers/cms/user.php`, `models/user_model.php`, `controllers/cms/cms.php` (`forgot_password`), `helpers/phsite_helper.php` (`generateHash`, `gen_md5_password`, `email_user_info`), `config/constants.php`. Code reading only; no non-admin account was available to test permissions.

## 1. Data
`s_users` + `r_sites_users` (`rel_id`, `site_id`, `user_id`, `admin`) + `c_metadata` scope `users` for profile fields. Password = `salt(10 chars of md5(uniqid(rand()))) . sha1(salt . plain)` (`generateHash()`, `SALT_LENGTH=10`, `User_model::checkPassword()`). Login joins `r_sites_users` on the configured `site_id`, so **no `r_sites_users` row = no login**. Session keys: `user_id, username, name_first, name_last, timezone, admin, default_lang, email`.

## 2. Screens and permissions
| URL | Method | Behaviour |
|---|---|---|
| `cms/user` | `index()` | Loads the current user. If `admin != 1` it `echo`es "not admin" (debug output) and lists only their own edit link; admins see all site users (`last, first`) linking to `cms/user/edit/id/{id}`. |
| `cms/user/edit[/id/{id}][/lang/{iso3}]` | `edit()` | One URL for create (no id), edit and POST. Sidebar: "edit by language" for profile fields. |
| `cms/user/user_meta_fields` | `user_meta_fields()` | Assign custom fields to users (`r_fields` scope `users`, `04-custom-fields.md` 2.3). |

**Permission model** = `r_sites_users.admin` (0 basic, 1 admin), cached in the session. Enforcement is **UI-level only**: the `admin` dropdown shows only if the session user is admin, otherwise a hidden `admin` input carries the current value. The controller never checks that a non-admin edits only their own id, nor that only admins create users, and `_process_edit()` reads `admin` straight from POST. So any logged-in user can open `cms/user/edit/id/{any}` and post `admin=1` (privilege escalation). There is no delete action.

## 3. Create / update (`_process_edit()` + `User_model`)
| Field | Rules |
|---|---|
| `name_first`, `name_last` | `required` (DB varchar(20) not validated) |
| `username` | `required\|min_length[8]\|alpha_dash\|callback_username_unique` (global; same row allowed). DB varchar(20) |
| `timezone` | `required\|is_timezone` |
| `admin` | `required\|is_natural` (values above 1 pass) |
| `default_lang` | `required\|alpha\|exact_length[3]` (CMS UI language) |
| `email` | `required\|valid_email` |
| `password`, `password_confirm` | when posted or no `user_id`: `required\|min_length[8]\|alpha_dash`; confirm adds `matches[password]`. **Only letters, digits, `_`, `-` allowed.** |
| profile fields | `value_{field_id}`: `required` + stored `field_validation` |

On success: `update_user()` (INSERT if `user_id` empty, else UPDATE; password hashed only when new/changed) -> `update_site_user()` (INSERT/UPDATE `r_sites_users` with `admin`) -> `update_metadata()` for profile fields. Message `update_success`. **No e-mail is sent** on create or password change (`email_user_info()` supports actions new/reset/change but only the reset flow calls it; a commented-out copy sits at the bottom of `user.php`).

Gotchas: no DB unique key on `username`; `site_rel_id` handling is muddled; `edit()` has `if ($this->User_model->temp_lang = '')` (assignment); `user_id`, `user_rel_id` and profile `meta_id`s come from POST and are trusted (a tampered POST can overwrite another user's rows); the password mismatch message is a hard-coded English string.

## 4. Delete
No UI. `User_model::delete_user()` removes only `r_sites_users` rows (an unused `$tables` array names non-existent `users`/`users_meta`); `remove_site_user()` does the same for one site. **No controller calls either.** `s_users` rows and their user metadata are never deleted.

## 5. Forgot password (`cms/forgot_password`, `Cms::forgot_password()`)
1. Public; a logged-in user is redirected to `cms`.
2. Fields `username` (`required|min_length[8]|alpha_dash`) and `email` (`required|is_email`; the label wrongly says "password").
3. `User_model::reset_password()` finds a row matching **both** `username` and `email`; no match returns FALSE (the page can reveal whether a pair exists).
4. New password = `gen_md5_password(8)` = `substr(md5(rand().rand()),0,8)` (**weak PRNG, 8 hex chars**), hashed and **saved immediately**, so the old password stops working before the mail arrives.
5. `email_user_info()` (CI `email`, from `phsite-cms@{host}`) mails the **plain-text** password, username and login URL (labels `user_email_subject_reset`, `user_email_reset`, `user_email`). If sending fails, the **new password is printed on the page** (`password_new_is`) and `print_debugger()` output is echoed.
6. No token, expiry, rate limit or CAPTCHA (login has a 3-attempt session lockout; this form has none). Anyone who knows a username and e-mail can lock the account out.

## 6. Authentication notes
`authenticate_user()` joins `r_sites_users`, compares hashes with `==` (not constant-time); no rehash on login, no session regeneration observed.
