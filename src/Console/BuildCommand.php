<?php

namespace Yveskhalil556\Updater\Console;

use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Yveskhalil556\Updater\Support\PathMatcher;
use Yveskhalil556\Updater\Support\VersionManager;
use ZipArchive;

class BuildCommand extends Command
{
    protected $signature = 'updater:build
        {release-version : The version of this release, e.g. 1.2.0}
        {--output= : Folder to write the zip to}
        {--without-vendor : Leave vendor/ out (the server then needs Composer)}';

    protected $description = 'Package this app as a release zip that the updater can install.';

    public function handle(): int
    {
        $version = VersionManager::normalize($this->argument('release-version'));
        $output = rtrim($this->option('output') ?: config('updater.build.output', storage_path('updater/builds')), '/\\');
        @mkdir($output, 0755, true);

        $exclude = PathMatcher::protected((array) config('updater.build.exclude', []));
        if ($this->option('without-vendor')) {
            $exclude[] = 'vendor';
        } elseif ($this->hasDevPackages()) {
            $this->warn('vendor/ contains dev packages. For a production release run `composer install --no-dev` first.');
        }

        $name = str_replace(' ', '-', strtolower((string) config('app.name', 'app'))).'-'.$version.'.zip';
        $file = $output.'/'.$name;
        @unlink($file);

        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE) !== true) {
            $this->error("Cannot create {$file}");

            return self::FAILURE;
        }

        $base = base_path();
        $count = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $item) {
            if (! $item->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($base) + 1));

            if (PathMatcher::matches($relative, $exclude)) {
                continue;
            }

            $zip->addFile($item->getPathname(), $relative);
            $count++;
        }

        $zip->addFromString('VERSION', $version.PHP_EOL);
        $zip->close();

        $sha = hash_file('sha256', $file);

        $this->info("Built {$file}");
        $this->line("  {$count} files, ".round(filesize($file) / 1048576, 1).' MB');
        $this->line("  SHA-256: {$sha}");
        $this->newLine();
        $this->line('Publish it as a GitHub release asset (tag v'.$version.'), upload it on the update page,');
        $this->line('or describe it in your JSON feed:');
        $this->line(json_encode(['version' => $version, 'url' => "https://your-server/releases/{$name}", 'sha256' => $sha, 'changelog' => '…'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    protected function hasDevPackages(): bool
    {
        $installed = json_decode((string) @file_get_contents(base_path('vendor/composer/installed.json')), true);

        return ! empty($installed['dev-package-names'] ?? []) && ($installed['dev'] ?? false);
    }
}
