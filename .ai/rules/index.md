# .ai/rules – Project Guidelines

This directory contains area-grouped rules for this Laravel application.
Before creating or editing any file, open this index and follow all matching rules.

---

## Available Rule Files

| Glob | Description |
|------|-------------|
| `app/Models/*.php` | Eloquent model conventions |
| `app/Http/Controllers/*.php` | Controller patterns |
| `app/Filament/Resources/*.php` | Filament Resource guidelines |
| `database/migrations/*.php` | Migration patterns |
| `database/seeders/*.php` | Seeder guidelines |
| `routes/web.php` | Route conventions |
| `routes/api.php` | API route conventions |
| `specs/*.md` | Spec document conventions |
| `tests/**/*.php` | Test patterns |

---

## General Conventions (Apply Always)

- **Follow Laravel conventions**: Use `php artisan make:` commands where possible
- **Pest over PHPUnit**: This project uses Pest; follow its patterns
- **Laravel Pint**: Run `vendor/bin/pint --format agent` before committing PHP changes
- **Larastan**: Ensure `vendor/bin/larastan` passes; fix errors before committing
- **No raw SQL**: Use Eloquent/query builders; bound parameters only
- **CSRF protection**: All state-changing forms must include `@csrf`
- **Output escaping**: Blade `{{ }}` escapes by default; use `{{-- --}}` only for sanitised content
- **Idempotent seeders**: Use `updateOrCreate` on natural keys; safe to re-run in production
- **No legacy data migration**: Legacy `phsite_` tables are ignored; defaults from seeders only

---

## Package-Specific Rules

### Filament Resources (`app/Filament/Resources/*.php`)

- Resources must extend `Filament\Resources\Resource`
- `getModel()` must return the correct Eloquent model
- `canViewAny()`, `canCreate()`, `canEdit()`, `canDelete()` delegate to Gates/Policies
- Bulk actions use `Action::make()` with proper authorization
- Forms use `Forms\Components\Builder` with shared save Actions

### Custom Fields (`app/Models/*`, `database/seeders/FieldSeeder.php`)

- Field definitions stored in `fields` table
- Field assignments in `field_assignments` table
- Values stored as JSON on owning records (no EAV `field_values` table)
- `fields.handle`: unique, `^[a-z][a-z0-9_]*$`, not a reserved view key
- Translatable fields stored on `content_translations`; language-neutral on parent

### Auth & Users (`app/Http/Controllers/AuthController.php`, `app/Models/User.php`)

- Roles: `Role` enum (`Admin`, `Editor`) on `users.role`
- Gates: `manage-users`, `manage-settings`, `manage-structure` = admin only
- Passwords: `Hash::make()`, `Password::min(12)`; no legacy SHA-1 support
- Forgot password: Laravel reset flow (email-only, single-use token)
- Never email plaintext passwords

### Database Migrations

- InnoDB, `utf8mb4` charset
- Real foreign keys where appropriate
- `NULL` instead of legacy sentinels (`0`, `''`)
- Soft deletes where specified; multi-table deletes in transactions
- Indexes: slug per language, `parent_id`, `sort_order`, publish/expiry dates

---

## Quality Gates

- **Pint**: `vendor/bin/pint --format agent` must pass
- **PHPStan**: `vendor/bin/larastan` must pass; fix errors before committing
- **Pest**: `vendor/bin/pest --compact` must pass on SQLite and MySQL 8
- **CI**: GitHub Actions runs all three on every PR

---

## Adding New Rules

1. Create a new markdown file in `.ai/rules/` with a descriptive name
2. Add an entry to `index.md` with the glob pattern and description
3. Reference the new rule in relevant specs or code comments
4. Ensure the rule applies to all files matching the glob, not just one file

---

**Last updated:** 2026-12-04