<?php

namespace Yveskhalil556\Updater\Support;

use Illuminate\Support\Facades\Cache;
use Yveskhalil556\Updater\Sources\GitHubSource;
use Yveskhalil556\Updater\Sources\JsonSource;
use Yveskhalil556\Updater\Sources\UpdateSource;

class VersionManager
{
    protected const CACHE_KEY = 'updater.latest';

    /** "v1.2" -> "1.2.0" */
    public static function normalize(string $version): string
    {
        $version = ltrim(trim($version), 'vV');
        $parts = explode('.', preg_replace('/[-+].*$/', '', $version));
        $suffix = preg_match('/([-+].*)$/', $version, $m) ? $m[1] : '';

        while (count($parts) < 3) {
            $parts[] = '0';
        }

        return implode('.', $parts).$suffix;
    }

    public function current(): string
    {
        $file = config('updater.version_file', base_path('VERSION'));
        $value = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return $value !== '' ? self::normalize($value) : '0.0.0';
    }

    public function writeVersion(string $version): void
    {
        file_put_contents(config('updater.version_file', base_path('VERSION')), self::normalize($version).PHP_EOL);
    }

    public function isNewer(string $version, ?string $than = null): bool
    {
        return version_compare(self::normalize($version), $than ?? $this->current(), '>');
    }

    public function source(): ?UpdateSource
    {
        return match (config('updater.source')) {
            'github' => new GitHubSource,
            'json' => new JsonSource,
            default => null,
        };
    }

    /**
     * Latest release from the configured source (cached).
     *
     * @return array{release: ?Release, error: ?string, checked_at: string}
     */
    public function latest(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        $source = $this->source();

        if (! $source) {
            return ['release' => null, 'error' => null, 'checked_at' => now()->toIso8601String()];
        }

        $data = Cache::remember(self::CACHE_KEY, now()->addMinutes((int) config('updater.check_interval', 60)), function () use ($source) {
            try {
                return ['release' => $source->latest()?->toArray(), 'error' => null, 'checked_at' => now()->toIso8601String()];
            } catch (\Throwable $e) {
                return ['release' => null, 'error' => $e->getMessage(), 'checked_at' => now()->toIso8601String()];
            }
        });

        // Errors are not worth caching for an hour.
        if ($data['error']) {
            Cache::forget(self::CACHE_KEY);
        }

        return [
            'release' => $data['release'] ? new Release(
                $data['release']['version'],
                $data['release']['url'],
                $data['release']['changelog'],
                $data['release']['sha256'],
                $data['release']['published_at'],
            ) : null,
            'error' => $data['error'],
            'checked_at' => $data['checked_at'],
        ];
    }

    /** Re-resolve the release with download headers (tokens are never cached). */
    public function freshRelease(): ?Release
    {
        return $this->source()?->latest();
    }

    public function forgetLatest(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function updateAvailable(): ?Release
    {
        $release = $this->latest()['release'];

        return $release && $this->isNewer($release->version) ? $release : null;
    }

    // ---- History ---------------------------------------------------------------

    public function history(): array
    {
        $file = $this->historyFile();

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    public function addHistory(array $entry): void
    {
        $history = $this->history();
        array_unshift($history, $entry + ['at' => now()->toIso8601String()]);
        @mkdir(dirname($this->historyFile()), 0755, true);
        file_put_contents($this->historyFile(), json_encode(array_slice($history, 0, 50), JSON_PRETTY_PRINT));
    }

    protected function historyFile(): string
    {
        return storage_path('updater/history.json');
    }
}
