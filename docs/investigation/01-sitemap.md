# phSite CMS – Sitemap & Controller Map

Legacy CodeIgniter 1.7.3 / PHP 5.6 app. All URLs below are relative to `http://legacy.lndo.site/index.php/`.
Controller paths are relative to `system/application/controllers/`.

## How this was gathered
- Menu code read from `system/application/libraries/MY_Controller.php` (`_load_cms_menu_content/media/setup`) and `views/cms/setup_menu.php`.
- Routes read from `system/application/config/routes.php`.
- Logged in as the admin user with curl (cookie jar) and fetched `/cms`; every `href` in the rendered menu was collected. Each URL below was then requested with that session and the HTTP status recorded.
- **REA caveat:** the REA `capture_browser_scenario` attempt failed. The site 307-redirects `http://` to `https://legacy.lndo.site`, and the REA-launched Chromium blocked that request (`net::ERR_BLOCKED_BY_CLIENT`). The menu data therefore comes from curl plus source code, not from REA.

## Routing summary (`config/routes.php`)
| Pattern | Maps to |
|---|---|
| default controller | `parser` |
| `cms` | `cms/cms/index` |
| `cms/login`, `cms/logout`, `cms/forgot_password` | `cms/cms/login`, `logout`, `forgot_password` |
| `cms/content/([^edit\|^site_map]{1})/?(.*)` | `cms/content/index/$1/$2` (regex character class, fragile) |
| `cms/([content\|install\|media\|setup\|user]{1})(.*)` | `cms/$1$2` (character class, not an alternation) |
| `image/(root\|browser\|embed\|ajax_preview)`, `image...` | `image/*` |
| `filetree...`, `feed...`, `search...` | `filetree/index`, `feed/index`, `search` |
| `test...` | `test` (no such controller exists) |
| `(.*)` | `parser/index/$1` (public front-end catch-all) |

## CMS (admin) pages

Controllers below call `_authenticate()` in their constructor unless noted. Unauthenticated users are redirected to `cms/login`.

### Entry / authentication – `cms/cms.php` (class `Cms`)
| URL | Method | Notes |
|---|---|---|
| `cms` | `index()` | Dashboard "phSite CMS home"; lists 5 recently added content items with edit links. Author links only for admins. |
| `cms/login` | `login()` | Public. Fields `username`, `password`, `submit`. Rules: required, min 8, alpha_dash. Lockout after 3 failed attempts (session counter). Success sets session and redirects to `cms`. |
| `cms/logout` | `logout()` | Destroys session (unless locked out), redirects to `/`. |
| `cms/forgot_password` | `forgot_password()` | Public. Fields `username`, `email`; resets and emails the password. |

### Content menu – `cms/content.php` (class `Content`)
| Menu item | URL | Method |
|---|---|---|
| Find Content | `cms/content` | `index()` (`_process_manage()`; bulk delete/publish/unpublish/show/hide) |
| Create new (type dropdown + "Go") | `cms/content/edit/type/{type_id}` | `edit()` |
| Edit item (from lists) | `cms/content/edit/id/{id}/lang/{iso3}` | `edit()` |
| (not in menu) | `cms/content/search` | `search()` |
| (not in menu) | `cms/content/attachments/...` | `attachments()` (id from URI segment 4) |
| (not in menu) | `cms/content/sort_content/...` | `sort_content()` |

Content types in this DB: 1 Page, 2 Post, 3 Blog Index, 4 Gallery. `cms/content/site_map` returned 404.

### Media menu – `cms/media.php` (class `Media`)
| Menu label (live) | URL | Method |
|---|---|---|
| (index) | `cms/media` | `index()` redirects to `cms/media/manage/` |
| Manage media | `cms/media/manage` | `manage()` |
| Scan for media | `cms/media/scan` | `scan()` – **returned HTTP 500** in this environment (not diagnosed) |
| Upload media | `cms/media/upload` | `upload()` |
| New external media link | `cms/media/edit` | `edit()` |
| Reset image cache | `cms/media/cache` | `cache()` |
| (not in menu) | `cms/media/reset_cache` | `reset_cache()` |

### Setup menu – `cms/setup.php` (class `Setup`)
Markup in `views/cms/setup_menu.php`. Group headings are plain text; only the leaf items are links.

| Group | Menu label (live) | URL | Method |
|---|---|---|---|
| (index) | | `cms/setup` | `index()` |
| Data structure | Content Types | `cms/setup/content_types` | `content_types()`; edit form `content_type_edit()` |
| Data structure | Media Types | `cms/setup/media_types` | `media_types()`; edit form `media_type_edit()` |
| Data structure | Fields | `cms/setup/fields` | `fields()`; edit form `field_edit()` |
| Data structure | Value lists | `cms/setup/lists` | `lists()`; edit form `list_edit()` |
| Site | Site preferences | `cms/setup/site_preferences` | `site_preferences()` |
| Site | Site metadata > one link per language (e.g. English) | `cms/setup/site_metadata/lang/{iso3}` | `site_metadata()` |
| Site | Site metadata fields | `cms/setup/site_meta_fields` | `site_meta_fields()` |
| (top level) | Languages | `cms/setup/languages` | `languages()` |

### Users (listed in the Setup menu) – `cms/user.php` (class `User`)
| Menu label (live) | URL | Method |
|---|---|---|
| Edit Users | `cms/user` | `index()` |
| (edit/add a user) | `cms/user/edit/id/{id}` | `edit()` |
| User profile fields | `cms/user/user_meta_fields` | `user_meta_fields()` |

### Other CMS controllers (no menu entry)
| URL | File | Notes |
|---|---|---|
| `cms/upload` | `cms/upload.php` | `index()` calls `_authenticate()` inside the method, not the constructor. Directory-aware upload. |
| `cms/install` | `cms/install.php` | Installer wizard (extends `Controller`, not `MY_Controller`). **No authentication check.** Returned 200 on an installed site. |

### Footer / external links
`logout` (`cms/cms.php`), the public site root, and `https://example.com`.

## Public / helper controllers (outside `cms/`)
No `_authenticate()` / session check appears in any of these files.

| URL | File | Notes |
|---|---|---|
| `/` and any unmatched path | `parser.php` (`Parser`) | Public front-end renderer; resolves URI segments to content/media (default controller + catch-all route). |
| `search` (POST `search-text`), `search/k` | `search.php` (`Search`) | Site search. |
| `feed/rss/{lang}`, `feed/atom/{lang}` | `feed.php` (`Feed`) | RSS and Atom feeds. |
| `image`, `image/root`, `image/browser`, `image/embed`, `image/ajax_preview` | `image.php` (`Image`) | Image resize/preview and the picker used by the editor. |
| `filetree` (POST `dir`) | `filetree.php` (`Filetree`) | Directory listing for jqueryFileTree from a user-supplied `dir`. |

## Observations for the rebuild
- Session auth: login stores `user_id`, `username`, `name_first`, `name_last`, `timezone`, `admin`, `default_lang`, `email`. `admin` is the only role distinction seen so far.
- Shared chrome (menus, labels, site metadata) is built in `libraries/MY_Controller.php`; labels come from `system/application/language/*/cms_lang.php`.
- Security items to address: unauthenticated `cms/install`, `filetree` and `image/*`; `filetree` uses a client-supplied path; state-changing actions reachable by GET (e.g. `cms/media/cache`, `cms/media/reset_cache`).
- Status check with an admin session: every URL listed returned 200 except `cms/content/site_map` (404) and `cms/media/scan` (500). A 200 does not prove a page works, only that it responded.
- Not verified: per-role menu differences (only the admin account was used) and the `filetree`/`image` auth behaviour was judged from source, not tested without a session.
