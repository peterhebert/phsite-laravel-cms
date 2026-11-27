# 03 – Authentication, Roles & Multilingual Routing

Legacy CodeIgniter 1.7.3 / PHP 5.6. URLs are relative to `http://legacy.lndo.site/index.php/`. Paths are relative to `system/application/`. Table names are written without the `phsite_` prefix (see `02-database.md`).

## How this was gathered
- **Live capture was done with curl, not REA.** `capture_browser_scenario` could not be used. Earlier (see `01-sitemap.md`) the REA Chromium blocked the site, and this time connect mode needed a CDP `target_id` for an already-running browser, which is not available. The data below is raw HTTP from curl against the live Lando site. The login worked over plain `http://`.
- Source read: `controllers/cms/cms.php`, `controllers/cms/user.php`, `controllers/parser.php`, `libraries/MY_Controller.php`, `libraries/MY_Model.php`, `models/{user,site,content}_model.php`, `helpers/phsite_helper.php`, `config/{config,constants,routes,autoload,phsite_prefs}.php`.

---

## 1. Live login capture

### 1.1 Form (`GET cms/login`, 200)
```html
<form action="http://legacy.lndo.site/index.php/cms/login" method="post" id="login">
  <input name="username" id="username" type="text" />
  <input name="password" id="password" type="password" />
  <input name="submit" type="submit" value="Submit" />
</form>
<a href="…/cms/forgot_password">Forgot Password?</a>
```
No CSRF token. The server only checks that `submit` is non-empty. The page also holds an unrelated site-search form posting to `cms/content/search`.

### 1.2 An anonymous visit already sets a session cookie
`GET cms/login` returns **two** `Set-Cookie: ci_session=…` headers (path `/`, `Max-Age=7200`); the second adds `attempts = "0"`. URL-decoded, the cookie is a PHP-serialized array followed by a 32-hex suffix:
```
a:4:{s:10:"session_id";s:32:"<32 hex>";s:10:"ip_address";s:10:"<ip>";
     s:10:"user_agent";s:11:"curl/8.14.1";s:13:"last_activity";s:10:"1795559970";}<32 hex>
```

### 1.3 Successful login
```
POST /index.php/cms/login
Content-Type: application/x-www-form-urlencoded
username=<admin-username>&password=<password>&submit=Login

HTTP/1.1 302 Found
Location: http://legacy.lndo.site/index.php/cms
Set-Cookie: ci_session=<a:5 …>    (attempts added)
Set-Cookie: ci_session=<a:13 …>   (final logged-in cookie)
```
| Fact | Observed |
|---|---|
| Name / path / lifetime | `ci_session`, `/`, `Max-Age=7200` (2 h) |
| Flags | **No `HttpOnly`, `Secure` or `SameSite`** |
| Content | Plain serialized array in the cookie (`sess_encrypt_cookie = FALSE`) plus a 32-hex suffix |
| `session_id` before vs after login | **Identical**, so the id is not regenerated on login (session fixation) |
| Server-side store | None (`sess_use_database = FALSE`); all state is in the cookie |

### 1.4 Other flows captured
| Request | Result |
|---|---|
| `GET cms` with no cookie | `302 → cms/login` |
| `POST cms/login`, wrong password | `200`, form re-rendered: "Login failed, please try again" and "1 failed login attempt has been made. 2 attempts remain" |
| `GET cms/logout` with a session | `302 → http://legacy.lndo.site/index.php` |
| `GET cms/login` while logged in | Redirects to `cms` per code (`cms.php` 111–115); not re-tested live |

---

## 2. Authentication code

### 2.1 Routes
`cms/login`, `cms/logout`, `cms/forgot_password` map to `cms/cms/{login,logout,forgot_password}` (`config/routes.php`). The other `cms/*` routes use a character-class regex (`[content|install|media|setup|user]{1}`) that matches a single *character*. It works only by accident for the existing controllers; do not copy it.

### 2.2 Login algorithm (`Cms::login()`)
1. If `session.user_id` is set → `redirect('cms')`.
2. Load labels and site metadata; initialise `session.attempts = 0` if empty.
3. Only when `POST submit != ''`:
   - Rules: `username` = `required|min_length[8]|alpha_dash`, `password` = `required|min_length[8]|alpha_dash`. **A password shorter than 8 characters, or with characters outside `a-zA-Z0-9_-`, can never log in.**
   - If valid → `User_model::authenticate_user()` (`temp_value` = username, `tmp_pwd` = password).
   - Success → set the session (§2.3) and `redirect('cms')`.
   - Bad credentials → `attempts++`, message `login_failed`. A validation failure shows the errors and does **not** increment `attempts`.
4. Lockout display: `attempts <= 0` nothing; `1–2` "Nth attempt, M remain"; **`>= 3`** → `sess_destroy()`, `attempts` re-stored, form hidden, `login_lockout` shown.
   - The counter lives in the **client cookie**; dropping the cookie resets it. There is no IP or username throttle.
5. `logout()`: destroys the session unless `attempts >= 3`, then `redirect('')`.

### 2.3 Session payload keys
Set at login (`cms.php` 151–162):

| Key | Source | Live value |
|---|---|---|
| `session_id`, `ip_address`, `user_agent`, `last_activity` | CI core | — |
| `attempts` | login counter | `"0"` |
| `user_id` | `s_users.user_id` | `"1"` |
| `username` | `s_users.username` | `<admin-username>` |
| `name_first`, `name_last` | `s_users` | `<first>`, `<last>` |
| `timezone` | `s_users.timezone` | `America/Toronto` |
| `admin` | `r_sites_users.admin` | `"1"` |
| `default_lang` | `s_users.default_lang` (CMS UI language) | `eng` |
| `email` | `s_users.email` | `admin@example.com` |

Another session key: `message`, set in `content.php` ~1060 and read then unset at ~468–471.

Session config (`config/config.php`): `sess_cookie_name = ci_session`, `sess_expiration = 7200`, `sess_encrypt_cookie = FALSE`, `sess_use_database = FALSE`, `sess_match_ip = FALSE`, `sess_match_useragent = TRUE`, `sess_time_to_update = 300`, **`encryption_key = ""`**, `global_xss_filtering = TRUE`. There is no CSRF protection.

> **Unverified:** I assume the 32-hex suffix is CI 1.7's `md5(serialized . encryption_key)`. I did not read `system/libraries/Session.php`. If so, with an empty key the cookie is forgeable (a user could set `admin=1`). Do not port this mechanism.

