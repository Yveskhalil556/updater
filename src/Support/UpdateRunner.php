<?php

namespace Yveskhalil556\Updater\Support;

use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Runs an update one step at a time. Every step that can fail without
 * touching the app (download, unpack, dependencies, backup) runs first.
 */
class UpdateRunner
{
    public const DONE = 'done';
    public const SKIPPED = 'skipped';
    public const WARNING = 'warning';
    public const FAILED = 'failed';

    public function __construct(protected UpdateState $state, protected VersionManager $versions)
    {
    }

    // ---- Preparing ----------------------------------------------------------

    public function prepareRemote(): array
    {
        $this->ensureIdle();

        $release = $this->versions->freshRelease();

        if (! $release) {
            throw new RuntimeException('No release found.');
        }

        if (! $this->versions->isNewer($release->version)) {
            throw new RuntimeException("Version {$release->version} is not newer than the installed {$this->versions->current()}.");
        }

        $this->begin([
            'source' => 'remote',
            'to' => $release->version,
            'url' => $release->url,
            'sha256' => $release->sha256,
            'headers' => $release->headers,
            'changelog' => $release->changelog,
        ]);

        return $this->state->get();
    }

    public function prepareUpload(UploadedFile $file, ?string $version = null): array
    {
        $this->ensureIdle();

        $id = $this->newId();
        $dir = $this->state->dir("runs/$id");
        @mkdir($dir, 0755, true);
        $file->move($dir, 'download.zip');

        return $this->prepareLocalZip($id, $version);
    }

    /** Use a zip that is already on this server (copied, the original is kept). */
    public function prepareZip(string $path, ?string $version = null): array
    {
        $this->ensureIdle();

        if (! is_file($path)) {
            throw new RuntimeException("File not found: {$path}");
        }

        $id = $this->newId();
        $dir = $this->state->dir("runs/$id");
        @mkdir($dir, 0755, true);
        copy($path, $dir.'/download.zip');

        return $this->prepareLocalZip($id, $version);
    }

    protected function prepareLocalZip(string $id, ?string $version): array
    {
        $dir = $this->state->dir("runs/$id");
        $version = $version ?: $this->versionInsideZip($dir.'/download.zip');

        if (! $version) {
            $this->deleteDir($dir);
            throw new RuntimeException('The zip has no VERSION file. Enter the version number in the form.');
        }

        $this->begin(['source' => 'upload', 'to' => VersionManager::normalize($version)], $id);

        return $this->state->get();
    }

    protected function begin(array $data, ?string $id = null): void
    {
        $id ??= $this->newId();
        @mkdir($this->state->dir("runs/$id"), 0755, true);

        $this->state->clear();
        $this->state->put($data + [
            'id' => $id,
            'token' => Str::random(48),
            'from' => $this->versions->current(),
            'status' => 'ready',
            'created_at' => now()->toIso8601String(),
            'user' => auth()->user()?->email ?? (app()->runningInConsole() ? 'console' : null),
            'steps' => [],
        ]);
    }

    protected function ensureIdle(): void
    {
        if ($this->state->exists() && $this->state->get('status') === 'running') {
            throw new RuntimeException('Another update is already running.');
        }

        if ($this->state->exists()) {
            $this->discardRun();
        }
    }

    // ---- Steps --------------------------------------------------------------

    /**
     * @return array<string, array{label: string, command: string}>
     */
    public function steps(): array
    {
        $steps = [
            'preflight' => ['label' => 'Check server', 'command' => 'zip, disk space, permissions'],
            'download' => ['label' => 'Download release', 'command' => 'GET '.Str::limit((string) ($this->state->get('url') ?? 'uploaded zip'), 60)],
            'extract' => ['label' => 'Unpack release', 'command' => 'unzip download.zip'],
            'dependencies' => ['label' => 'Prepare dependencies', 'command' => 'composer install --no-dev (only if needed)'],
            'backup' => ['label' => 'Back up files & database', 'command' => 'storage/updater/backups/'.$this->state->get('id')],
            'maintenance' => ['label' => 'Maintenance mode on', 'command' => 'php artisan down'],
            'files' => ['label' => 'Copy new files', 'command' => 'copy release → app'],
            'migrate' => ['label' => 'Run migrations', 'command' => 'php artisan migrate --force'],
        ];

        foreach ((array) config('updater.tasks', []) as $i => $task) {
            $steps["task.$i"] = ['label' => $task['label'] ?? $task['command'], 'command' => 'php artisan '.$task['command']];
        }

        return $steps + [
            'cache' => ['label' => 'Refresh caches', 'command' => 'php artisan optimize:clear'],
            'up' => ['label' => 'Back online', 'command' => 'php artisan up'],
            'finalize' => ['label' => 'Finish', 'command' => 'VERSION → '.$this->state->get('to')],
        ];
    }

    /**
     * @return array{status: string, output: string, cookie?: mixed}
     */
    public function run(string $step): array
    {
        if (! $this->state->exists()) {
            return ['status' => self::FAILED, 'output' => 'No update in progress.'];
        }

        if (! array_key_exists($step, $this->steps())) {
            return ['status' => self::FAILED, 'output' => "Unknown step [$step]."];
        }

        @set_time_limit(900);
        @ignore_user_abort(true);

        $this->state->put(['status' => 'running']);
        $this->state->setStep($step, 'running');

        try {
            $result = match (true) {
                $step === 'preflight' => $this->preflight(),
                $step === 'download' => $this->download(),
                $step === 'extract' => $this->extract(),
                $step === 'dependencies' => $this->dependencies(),
                $step === 'backup' => $this->backup(),
                $step === 'maintenance' => $this->maintenance(),
                $step === 'files' => $this->files(),
                $step === 'migrate' => $this->migrate(),
                str_starts_with($step, 'task.') => $this->task((int) substr($step, 5)),
                $step === 'cache' => $this->cache(),
                $step === 'up' => $this->up(),
                $step === 'finalize' => $this->finalize(),
            };
        } catch (\Throwable $e) {
            $result = ['status' => self::FAILED, 'output' => $e->getMessage()];
        }

        if ($step !== 'finalize' || $result['status'] === self::FAILED) {
            $this->state->setStep($step, $result['status']);
            $this->state->put(['status' => $result['status'] === self::FAILED ? 'failed' : 'running']);
        }

        return $result;
    }

    protected function preflight(): array
    {
        $lines = [];

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required.');
        }
        $lines[] = 'zip extension: OK';

        foreach (['', 'app', 'config', 'database', 'public', 'resources', 'routes', 'vendor'] as $path) {
            $full = base_path($path);
            if (is_dir($full) && ! is_writable($full)) {
                throw new RuntimeException("Not writable: {$full}");
            }
        }
        $lines[] = 'App folders writable: OK';

        $free = @disk_free_space(base_path());
        if ($free !== false && $free < 200 * 1024 * 1024) {
            throw new RuntimeException('Less than 200 MB of free disk space.');
        }
        $lines[] = 'Free disk space: '.($free !== false ? round($free / 1073741824, 1).' GB' : 'unknown');
        $lines[] = 'Updating '.$this->state->get('from').' → '.$this->state->get('to');

        return ['status' => self::DONE, 'output' => implode("\n", $lines)];
    }

    protected function download(): array
    {
        $zip = $this->runDir('download.zip');

        if ($this->state->get('source') === 'upload') {
            return ['status' => self::SKIPPED, 'output' => 'Using the uploaded zip ('.$this->size($zip).').'];
        }

        $response = Http::withHeaders((array) $this->state->get('headers', []))
            ->timeout(600)
            ->withOptions(['sink' => $zip])
            ->get($this->state->get('url'));

        if (! $response->successful()) {
            throw new RuntimeException('Download failed: HTTP '.$response->status());
        }

        if ($sha = $this->state->get('sha256')) {
            if (! hash_equals(strtolower($sha), hash_file('sha256', $zip))) {
                throw new RuntimeException('Checksum mismatch: the downloaded file is not the published release.');
            }

            return ['status' => self::DONE, 'output' => 'Downloaded '.$this->size($zip).', SHA-256 verified.'];
        }

        return ['status' => self::DONE, 'output' => 'Downloaded '.$this->size($zip).'.'];
    }

    protected function extract(): array
    {
        $zipFile = $this->runDir('download.zip');
        $target = $this->runDir('extract');
        $this->deleteDir($target);

        $zip = new ZipArchive;
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('The release file is not a valid zip.');
        }
        $zip->extractTo($target);
        $count = $zip->numFiles;
        $zip->close();

        $root = $this->detectRoot($target);

        if (! is_file($root.'/composer.json') || ! is_file($root.'/artisan')) {
            throw new RuntimeException('This zip does not look like a Laravel app (no composer.json / artisan at its root).');
        }

        $this->state->put(['root' => $root]);

        return ['status' => self::DONE, 'output' => "Unpacked {$count} entries."];
    }

    protected function dependencies(): array
    {
        $root = $this->state->get('root');

        if (is_file($root.'/vendor/autoload.php')) {
            return ['status' => self::SKIPPED, 'output' => 'The release includes vendor/: nothing to install.'];
        }

        $newLock = $root.'/composer.lock';
        $oldLock = base_path('composer.lock');

        if (is_file($newLock) && is_file($oldLock) && hash_file('sha1', $newLock) === hash_file('sha1', $oldLock)) {
            return ['status' => self::SKIPPED, 'output' => 'composer.lock unchanged: keeping the current vendor/.'];
        }

        $composer = config('updater.composer_path', 'composer');
        $command = $composer.' install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts';

        try {
            $result = Process::path($root)->timeout(900)
                ->env(['COMPOSER_HOME' => $this->state->dir('composer')])
                ->run($command);
        } catch (\Throwable $e) {
            $result = null;
        }

        if (! $result || ! $result->successful()) {
            throw new RuntimeException(
                "The release needs different packages, but Composer could not install them on this server.\n"
                .trim($result?->errorOutput() ?? '')."\n"
                .'Tip: build releases with `php artisan updater:build` so they include vendor/.'
            );
        }

        return ['status' => self::DONE, 'output' => $this->clean($result->output()."\n".$result->errorOutput())];
    }

    protected function backup(): array
    {
        $root = $this->state->get('root');
        $dir = $this->state->dir('backups/'.$this->state->get('id'));
        @mkdir($dir.'/files', 0755, true);

        $replaced = [];
        $created = [];

        foreach ($this->releaseFiles($root) as $relative) {
            $current = base_path($relative);

            if (is_file($current)) {
                $copy = $dir.'/files/'.$relative;
                @mkdir(dirname($copy), 0755, true);
                if (! @copy($current, $copy)) {
                    throw new RuntimeException("Could not back up {$relative}.");
                }
                $replaced[] = $relative;
            } else {
                $created[] = $relative;
            }
        }

        $batch = Schema::hasTable('migrations') ? (int) DB::table('migrations')->max('batch') : 0;
        $lines = ['Backed up '.count($replaced).' files that will be replaced; '.count($created).' files are new.'];
        $status = self::DONE;

        if (config('updater.backup_database', true)) {
            try {
                $lines[] = (new DatabaseBackup)->create($dir);
            } catch (\Throwable $e) {
                $lines[] = 'Database backup skipped: '.$e->getMessage();
                $status = self::WARNING;
            }
        }

        file_put_contents($dir.'/manifest.json', json_encode([
            'from' => $this->state->get('from'),
            'to' => $this->state->get('to'),
            'created_at' => now()->toIso8601String(),
            'migration_batch' => $batch,
            'replaced' => $replaced,
            'created' => $created,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->writeRollbackScript($dir);

        $this->state->put([
            'backup' => $dir,
            'migration_batch' => $batch,
            'was_cached' => is_file(base_path('bootstrap/cache/config.php')),
        ]);

        $lines[] = 'Emergency rollback: php '.$this->relative($dir).'/rollback.php';

        return ['status' => $status, 'output' => implode("\n", $lines)];
    }

    protected function maintenance(): array
    {
        if (! config('updater.maintenance_mode', true)) {
            return ['status' => self::SKIPPED, 'output' => 'Maintenance mode disabled in config.'];
        }

        if (app()->isDownForMaintenance()) {
            return ['status' => self::SKIPPED, 'output' => 'The app is already in maintenance mode.'];
        }

        $secret = Str::random(40);
        Artisan::call('down', ['--secret' => $secret, '--retry' => 30]);
        $this->state->put(['maintenance' => true]);

        return [
            'status' => self::DONE,
            'output' => 'Visitors now see the maintenance page. You keep access to this page.',
            'cookie' => MaintenanceModeBypassCookie::create($secret),
        ];
    }

    protected function files(): array
    {
        $root = $this->state->get('root');
        $count = 0;

        foreach ($this->releaseFiles($root) as $relative) {
            $target = base_path($relative);
            @mkdir(dirname($target), 0755, true);

            if (! @copy($root.'/'.$relative, $target)) {
                throw new RuntimeException("Could not write {$relative}.");
            }
            $count++;
        }

        // Cached manifests/config describe the old code: drop them so the next
        // request rebuilds them from the new files.
        foreach (['packages.php', 'services.php', 'config.php', 'events.php'] as $cache) {
            @unlink(base_path('bootstrap/cache/'.$cache));
        }
        foreach (glob(base_path('bootstrap/cache/routes*.php')) ?: [] as $routes) {
            @unlink($routes);
        }

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        return ['status' => self::DONE, 'output' => "Copied {$count} files."];
    }

    protected function migrate(): array
    {
        $result = $this->artisan('migrate', ['--force' => true]);
        $this->state->put(['migrated' => true]);

        if ($result['status'] === self::FAILED) {
            throw new RuntimeException($result['output']);
        }

        return $result;
    }

    protected function task(int $index): array
    {
        $task = ((array) config('updater.tasks', []))[$index] ?? null;

        if (! $task) {
            return ['status' => self::SKIPPED, 'output' => 'Task not found.'];
        }

        $result = $this->artisan($task['command'], $task['options'] ?? []);

        if ($result['status'] === self::FAILED && ! ($task['stop_on_failure'] ?? true)) {
            $result['status'] = self::WARNING;
        }

        return $result;
    }

    protected function cache(): array
    {
        $result = $this->artisan('optimize:clear');

        if ($this->state->get('was_cached')) {
            $again = $this->artisan('optimize');
            $result['output'] .= "\n".$again['output'];
        }

        return $result;
    }

    protected function up(): array
    {
        if (! $this->state->get('maintenance')) {
            return ['status' => self::SKIPPED, 'output' => 'Maintenance mode was not used.'];
        }

        Artisan::call('up');
        $this->state->put(['maintenance' => false]);

        return ['status' => self::DONE, 'output' => 'The app is live again.'];
    }

    protected function finalize(): array
    {
        $to = $this->state->get('to');
        $this->versions->writeVersion($to);

        $this->versions->addHistory([
            'from' => $this->state->get('from'),
            'to' => $to,
            'status' => 'success',
            'source' => $this->state->get('source'),
            'user' => $this->state->get('user'),
            'backup' => $this->relative((string) $this->state->get('backup')),
        ]);

        $this->deleteDir($this->runDir());
        $this->pruneBackups();
        $this->versions->forgetLatest();
        $this->state->clear();

        return ['status' => self::DONE, 'output' => "Version {$to} is installed."];
    }

    // ---- Rollback -----------------------------------------------------------

    /**
     * Undo whatever the current update has changed so far.
     *
     * @return array{status: string, output: string}
     */
    public function rollback(?string $reason = null): array
    {
        if (! $this->state->exists()) {
            return ['status' => self::SKIPPED, 'output' => 'Nothing to roll back.'];
        }

        @set_time_limit(900);
        $lines = [];
        $ok = true;

        // 1. Migrations first: their down() methods live in the new files.
        if ($this->state->get('migrated')) {
            $before = (int) $this->state->get('migration_batch', 0);

            try {
                $guard = 0;
                while ((int) DB::table('migrations')->max('batch') > $before && $guard++ < 20) {
                    Artisan::call('migrate:rollback', ['--force' => true]);
                    $lines[] = $this->clean(Artisan::output());
                }
                $lines[] = $guard > 0 ? 'Migrations of this update rolled back.' : 'No migrations of this update had run: database unchanged.';
            } catch (\Throwable $e) {
                $ok = false;
                $lines[] = 'Could not roll back migrations: '.$e->getMessage();
                $lines[] = 'A database backup is in '.$this->relative((string) $this->state->get('backup'));
            }
        }

        // 2. Files.
        $backup = $this->state->get('backup');
        if ($backup && is_file($backup.'/manifest.json') && in_array($this->state->stepStatus('files'), [self::DONE, 'running', self::FAILED], true)) {
            [$restored, $removed] = $this->restoreFiles($backup);
            $lines[] = "Restored {$restored} files, removed {$removed} new files.";
        }

        foreach (['packages.php', 'services.php', 'config.php', 'events.php'] as $cache) {
            @unlink(base_path('bootstrap/cache/'.$cache));
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        // 3. Back online.
        if ($this->state->get('maintenance')) {
            Artisan::call('up');
            $lines[] = 'The app is live again.';
        }

        $this->versions->addHistory([
            'from' => $this->state->get('from'),
            'to' => $this->state->get('to'),
            'status' => $ok ? 'rolled back' : 'rollback incomplete',
            'source' => $this->state->get('source'),
            'user' => $this->state->get('user'),
            'error' => $reason,
            'backup' => $backup ? $this->relative($backup) : null,
        ]);

        $this->deleteDir($this->runDir());
        $this->state->clear();

        $lines[] = $ok ? 'Still on version '.$this->versions->current().'.' : 'Rollback finished with problems: check the messages above.';

        return ['status' => $ok ? self::DONE : self::WARNING, 'output' => implode("\n", array_filter($lines))];
    }

    /** Drop a prepared/failed run that never touched the app. */
    public function discardRun(): void
    {
        if ($this->state->exists() && $this->state->touchedApp()) {
            throw new RuntimeException('This update already changed the app: roll it back instead.');
        }

        if ($this->state->exists()) {
            $this->deleteDir($this->runDir());
            if ($backup = $this->state->get('backup')) {
                $this->deleteDir($backup);
            }
        }

        $this->state->clear();
    }

    /** @return array{0: int, 1: int} */
    public function restoreFiles(string $backup): array
    {
        $manifest = json_decode((string) file_get_contents($backup.'/manifest.json'), true);
        $restored = 0;
        $removed = 0;

        foreach ($manifest['replaced'] ?? [] as $relative) {
            $target = base_path($relative);
            @mkdir(dirname($target), 0755, true);
            if (@copy($backup.'/files/'.$relative, $target)) {
                $restored++;
            }
        }

        foreach ($manifest['created'] ?? [] as $relative) {
            if (@unlink(base_path($relative))) {
                $removed++;
            }
        }

        return [$restored, $removed];
    }

    // ---- Helpers ------------------------------------------------------------

    /** Relative paths of the release's files, minus preserved ones. */
    protected function releaseFiles(string $root): \Generator
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

            if (! $this->isPreserved($relative)) {
                yield $relative;
            }
        }
    }

    public function isPreserved(string $relative): bool
    {
        return PathMatcher::matches($relative, PathMatcher::protected((array) config('updater.preserve', [])));
    }

    /** GitHub zips wrap everything in one folder ("owner-repo-abc123/"). */
    protected function detectRoot(string $dir): string
    {
        $entries = array_values(array_diff(scandir($dir) ?: [], ['.', '..', '__MACOSX']));

        return count($entries) === 1 && is_dir($dir.'/'.$entries[0]) ? $dir.'/'.$entries[0] : $dir;
    }

    protected function versionInsideZip(string $file): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw new RuntimeException('The uploaded file is not a valid zip.');
        }

        $version = $zip->getFromName('VERSION');

        if ($version === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (preg_match('#^[^/]+/VERSION$#', $name)) {
                    $version = $zip->getFromIndex($i);
                    break;
                }
            }
        }

        $zip->close();

        return $version !== false && trim($version) !== '' ? trim($version) : null;
    }

    protected function writeRollbackScript(string $dir): void
    {
        $base = var_export(base_path(), true);

        file_put_contents($dir.'/rollback.php', <<<PHP
<?php
// Emergency rollback for this update, usable even when Laravel can't boot:
//   php {$this->relative($dir)}/rollback.php
// Restores the replaced files and removes the files the update added.
// Database changes are NOT undone here: a backup is in this folder.

\$backup = __DIR__;
\$base = {$base};
\$manifest = json_decode(file_get_contents(\$backup.'/manifest.json'), true);
\$restored = \$removed = 0;

foreach (\$manifest['replaced'] as \$file) {
    @mkdir(dirname(\$base.'/'.\$file), 0755, true);
    if (@copy(\$backup.'/files/'.\$file, \$base.'/'.\$file)) { \$restored++; }
}
foreach (\$manifest['created'] as \$file) {
    if (@unlink(\$base.'/'.\$file)) { \$removed++; }
}
foreach (['packages.php', 'services.php', 'config.php', 'events.php'] as \$cache) {
    @unlink(\$base.'/bootstrap/cache/'.\$cache);
}
@unlink(\$base.'/storage/framework/down');
@unlink(\$base.'/storage/updater/state.json');

echo "Restored \$restored files and removed \$removed new files (back to version {\$manifest['from']}).\\n";
echo "If migrations ran, restore the database from the backup in this folder.\\n";
PHP);
    }

    protected function pruneBackups(): void
    {
        $dirs = glob($this->state->dir('backups/*'), GLOB_ONLYDIR) ?: [];
        rsort($dirs);

        foreach (array_slice($dirs, max(1, (int) config('updater.keep_backups', 3))) as $old) {
            $this->deleteDir($old);
        }
    }

    protected function artisan(string $command, array $options = []): array
    {
        try {
            $code = Artisan::call($command, $options);

            return ['status' => $code === 0 ? self::DONE : self::FAILED, 'output' => $this->clean(Artisan::output()) ?: 'Done.'];
        } catch (\Throwable $e) {
            return ['status' => self::FAILED, 'output' => $e->getMessage()];
        }
    }

    protected function clean(string $output): string
    {
        $output = preg_replace('/\e\[[\d;]*[A-Za-z]/', '', $output);
        $output = preg_replace('/\s*\.{3,}\s*/', '  ', $output);

        return implode("\n", array_filter(array_map('trim', preg_split('/\R/', $output)), fn ($l) => $l !== ''));
    }

    protected function runDir(string $path = ''): string
    {
        return $this->state->dir('runs/'.$this->state->get('id').($path !== '' ? '/'.$path : ''));
    }

    protected function newId(): string
    {
        return now()->format('Ymd-His').'-'.Str::lower(Str::random(4));
    }

    protected function relative(string $path): string
    {
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    protected function size(string $file): string
    {
        $bytes = (int) @filesize($file);

        return $bytes > 1048576 ? round($bytes / 1048576, 1).' MB' : max(1, round($bytes / 1024)).' KB';
    }

    public function deleteDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }
}
