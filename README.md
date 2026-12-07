# Updater

**One-click updates for Laravel apps, from the browser.** Your app gets an update page
(`/admin/update`) that downloads a new version, backs everything up, installs it with a live
progress screen, and **rolls back automatically** if anything fails. Works with Laravel 11 and 12,
including shared hosting without SSH or Composer.

Pairs with [Launchpad](https://github.com/Yveskhalil556/launchpad): Launchpad installs your app the
first time, Updater installs every version after that.

## Installation

```bash
composer require yveskhalil556/updater
php artisan vendor:publish --tag=updater-config
echo 1.0.0 > VERSION
```

The app's current version lives in a `VERSION` file in the app root. The updater rewrites it
after every successful update.

Then choose where updates come from (in `.env`):

```dotenv
# GitHub releases
UPDATER_SOURCE=github
UPDATER_GITHUB_REPOSITORY=your-name/your-app
UPDATER_GITHUB_TOKEN=            # only for private repositories

# …or your own update server
UPDATER_SOURCE=json
UPDATER_JSON_URL=https://updates.example.com/my-app.json

# …or leave UPDATER_SOURCE empty to install uploaded zips only
```

## Who can open the update page

The page uses the middleware in `config/updater.php` (`['web', 'auth']` by default) **and** the
`manage-updates` gate. By default the gate allows everyone in the `local` environment and the
emails listed in `allowed_emails`. Define your own rule in a service provider:

```php
Gate::define('manage-updates', fn ($user) => $user->is_admin);
```

## What an update does

| # | Step | Notes |
|---|------|-------|
| 1 | Check server | zip extension, writable folders, free disk space |
| 2 | Download release | SHA-256 verified when the source provides one |
| 3 | Unpack release | must contain a Laravel app (`artisan`, `composer.json`) |
| 4 | Prepare dependencies | skipped when the zip has `vendor/` or `composer.lock` is unchanged; otherwise `composer install` runs **inside the unpacked release**, before your app is touched |
| 5 | Back up files & database | every file that will be replaced, plus SQLite copy / `mysqldump` (or a built-in PHP dumper) / `pg_dump` |
| 6 | Maintenance mode on | visitors see the maintenance page; the update page keeps working |
| 7 | Copy new files | protected paths are never touched (see below) |
| 8 | Run migrations | `migrate --force` |
| 9 | Your tasks | extra artisan commands from `tasks` in the config |
| 10 | Refresh caches | `optimize:clear` (and `optimize` again if the app was cached) |
| 11 | Back online | `up` |
| 12 | Finish | writes `VERSION`, records history, keeps the last 3 backups |

Everything that can fail without changing your app (download, unpack, dependencies, backup) runs
first.

**If any step fails, the update rolls back automatically.** It undoes the migrations of this
update, restores every replaced file, deletes the files the update added, and brings the app back
online on the previous version.

### Protected files

Never overwritten by an update and never included by `updater:build`, whatever the config says:
`.env`, `.git`, `storage/`, and database files (`database/*.sqlite`, `database/*.db`). Add your own
paths (wildcards allowed) to `preserve`, e.g. `public/uploads`.

## Building releases

```bash
composer install --no-dev          # production dependencies only
php artisan updater:build 1.2.0
```

This creates `storage/updater/builds/<app>-1.2.0.zip`, including `vendor/` and a `VERSION` file,
and prints its SHA-256. Shipping `vendor/` means the server never needs Composer.

Then publish it in one of these ways:

- **GitHub**: create a release with tag `v1.2.0` and attach the zip as an asset. Without an asset,
  GitHub's source zip is used and the server needs Composer.
- **Your own server**: upload the zip and serve a JSON feed:
  ```json
  { "version": "1.2.0", "url": "https://updates.example.com/my-app-1.2.0.zip",
    "sha256": "…", "changelog": "## What's new\n- …" }
  ```
- **Manual**: upload the zip on the update page.

The changelog (Markdown) is shown on the update page.

## Commands

| Command | Description |
|---|---|
| `php artisan updater:check` | Installed version and whether a newer one exists |
| `php artisan updater:run` | Update from the configured source (`--zip=path` for a local zip, `--force` to skip the question) |
| `php artisan updater:rollback` | Undo an unfinished update; `--backup=<name>` restores the files of an older backup |
| `php artisan updater:build 1.2.0` | Build a release zip (`--without-vendor`, `--output=dir`) |

### If the new code can't even start

Every backup folder contains a standalone script that doesn't need Laravel:

```bash
php storage/updater/backups/<backup-name>/rollback.php
```

It restores the replaced files and removes the new ones. Restore the database from the same folder
if migrations ran.

## "Update available" banner

Put this in your admin layout. It's only shown to users allowed by the `manage-updates` gate:

```blade
<x-updater::notice />
```

## Security notes

- The update page, upload and start actions are behind your middleware and the gate.
- Each running update gets a random one-time token; the step and rollback requests must send it.
  They run outside the session, so an update that replaces session data, or the session table,
  can still finish or roll back.
- Downloads are checked against the SHA-256 when the source provides one.

## License

MIT. See [LICENSE](LICENSE).
