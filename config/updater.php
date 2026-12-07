<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Current version
    |--------------------------------------------------------------------------
    | Read from the VERSION file in the app root (one line, e.g. "1.2.0").
    | The updater writes the new version there after every update.
    */
    'version_file' => base_path('VERSION'),

    /*
    |--------------------------------------------------------------------------
    | Where new versions come from
    |--------------------------------------------------------------------------
    | source: 'github', 'json' or null (null = only manual zip uploads).
    |
    | github: reads the latest release of `repository`. If the release has a
    |         .zip asset matching `asset` it is downloaded (recommended: build it
    |         with `php artisan updater:build`, it contains vendor/). Otherwise
    |         GitHub's source zip is used and `composer install` runs.
    |         `token` is needed for private repositories.
    |
    | json:   `url` returns {"version": "1.2.0", "url": "https://…/app.zip",
    |         "changelog": "…", "sha256": "…" (optional)}.
    */
    'source' => env('UPDATER_SOURCE', 'github'),

    'github' => [
        'repository' => env('UPDATER_GITHUB_REPOSITORY'),   // e.g. "your-name/your-app"
        'token' => env('UPDATER_GITHUB_TOKEN'),
        'asset' => '*.zip',
        'prereleases' => false,
    ],

    'json' => [
        'url' => env('UPDATER_JSON_URL'),
        'headers' => [],
    ],

    'allow_upload' => true,

    // Minutes between automatic checks for a new version (cached).
    'check_interval' => 60,

    /*
    |--------------------------------------------------------------------------
    | Update page
    |--------------------------------------------------------------------------
    | path:        URL of the update page.
    | middleware:  who can reach it. Access is also checked with the
    |              "manage-updates" gate: allowed in the local environment and
    |              for the emails below. Define your own gate to change it:
    |              Gate::define('manage-updates', fn ($user) => $user->is_admin);
    */
    'path' => 'admin/update',
    'middleware' => ['web', 'auth'],
    'allowed_emails' => [],

    /*
    |--------------------------------------------------------------------------
    | Files
    |--------------------------------------------------------------------------
    | preserve: paths (relative to the app root) that an update never touches.
    |           Wildcards are allowed, e.g. 'public/uploads/*'.
    */
    'preserve' => [
        '.env',
        'storage',
        'public/storage',
        'bootstrap/cache',
        'VERSION',
        'database/*.sqlite',
        'database/*.sqlite-*',
        'database/*.db',
        '.git',
        'node_modules',
    ],

    /*
    |--------------------------------------------------------------------------
    | Steps
    |--------------------------------------------------------------------------
    */
    'maintenance_mode' => true,

    // Back up the database before updating (SQLite file copy, mysqldump /
    // built-in dumper for MySQL & MariaDB, pg_dump for PostgreSQL).
    'backup_database' => true,

    // How many old backups to keep in storage/updater/backups.
    'keep_backups' => 3,

    // Used only when the release has no vendor/ and its composer.lock changed.
    'composer_path' => env('UPDATER_COMPOSER', 'composer'),

    'mysqldump_path' => env('UPDATER_MYSQLDUMP', 'mysqldump'),
    'pg_dump_path' => env('UPDATER_PG_DUMP', 'pg_dump'),

    // Extra artisan commands run after migrations (same format as Launchpad).
    'tasks' => [
        // ['label' => 'Reset permission cache', 'command' => 'permission:cache-reset'],
        // ['label' => 'Rebuild search index', 'command' => 'scout:import', 'options' => ['model' => 'App\\Models\\Product'], 'stop_on_failure' => false],
    ],

    /*
    |--------------------------------------------------------------------------
    | updater:build
    |--------------------------------------------------------------------------
    | Paths left out of release zips built with `php artisan updater:build`.
    */
    'build' => [
        'exclude' => [
            '.env', '.env.backup', '.git', '.github', '.idea', '.vscode', 'node_modules',
            'storage', 'tests', 'bootstrap/cache', 'public/storage', 'public/hot',
            'phpunit.xml', '.phpunit.result.cache', 'VERSION',
            'database/*.sqlite', 'database/*.sqlite-*', 'database/*.db',
        ],
        'output' => storage_path('updater/builds'),
    ],

];
