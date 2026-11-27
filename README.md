# PHSite Laravel CMS

An open-source, multilingual content management system built on **Laravel 13**. It is a ground-up rewrite of a legacy CodeIgniter CMS. No legacy data is migrated; all starter structure is created by idempotent seeders.

> **Status:** early development. The architecture is specified in [`specs/`](specs) and the legacy-system research lives in [`docs/investigation/`](docs/investigation).

## Planned stack

| Area | Choice |
|---|---|
| Framework | Laravel 13, PHP 8.3+ |
| Admin UI | Filament |
| Public frontend | Blade + Tailwind CSS + Alpine.js |
| Localization | `spatie/laravel-translatable`, 2-letter ISO 639-1 locales |
| Authorization | `users.role` enum (`Admin`, `Editor`) with Gates/Policies |
| Media | Custom `media` table + `intervention/image-laravel` |
| Tests / quality | Pest, Laravel Pint, Larastan (PHPStan level 5) |

Stack decisions are recorded in [`docs/investigation/07-stack-and-decisions.md`](docs/investigation/07-stack-and-decisions.md), which wins over older investigation files.

## Getting started (Lando)

Requirements: [Lando](https://lando.dev) and Docker.

```bash
git clone <your-fork-or-clone-url> phsite-laravel-cms
cd phsite-laravel-cms

lando start
lando composer install
cp .env.example .env
lando php artisan key:generate
```

Edit `.env` and set the first administrator (used by the admin seeder):

```dotenv
ADMIN_NAME="Your Name"
ADMIN_EMAIL=you@example.com
ADMIN_PASSWORD=choose-a-strong-unique-password
```

Then migrate and build assets:

```bash
lando php artisan migrate --seed
lando npm install
lando npm run build   # or: lando npm run dev
```

The site is served at the URL shown by `lando info` (by default `https://phsite-laravel-cms.lndo.site`). The Lando MySQL defaults in `.env.example` match the `database` service (`laravel` / `laravel` / `laravel`), which is only reachable inside Lando. Never reuse these values in production.

## Testing and code quality

Always run tooling through Lando:

```bash
lando php artisan test --compact     # Pest
lando ./vendor/bin/pint --test       # code style check (omit --test to fix)
lando ./vendor/bin/phpstan analyse   # Larastan, level 5
```

The test suite uses an in-memory SQLite database (see `phpunit.xml`), so it does not touch your Lando MySQL data.

The same three checks run in GitHub Actions on every push to `main` and every pull request (`.github/workflows/ci.yml`).

## Project layout

- `specs/`: phase-by-phase implementation specifications.
- `docs/investigation/`: read-only research on the legacy system.
- `.clinerules`, `AGENTS.md`, `CLAUDE.md`, `.agents/`, `.claude/`: AI coding-assistant guidance and skills used during development.

## Security

Do not commit `.env` or any credentials. If you find a vulnerability, please report it privately to the maintainer rather than opening a public issue.

## License

Released under the [MIT License](LICENSE).
