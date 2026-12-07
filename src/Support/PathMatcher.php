<?php

namespace Yveskhalil556\Updater\Support;

use Illuminate\Support\Str;

class PathMatcher
{
    /**
     * Never shipped in a build and never overwritten by an update, whatever
     * the (possibly older, published) config says: secrets, runtime data and
     * the live database.
     */
    public const ALWAYS_PROTECTED = [
        '.env',
        '.git',
        'storage',
        'database/*.sqlite',
        'database/*.sqlite-*',
        'database/*.db',
    ];

    public static function protected(array $configured): array
    {
        return array_values(array_unique(array_merge(self::ALWAYS_PROTECTED, $configured)));
    }

    /**
     * Does $relative (e.g. "database/database.sqlite") match any pattern?
     * Plain patterns match the path itself and everything below it;
     * patterns with * use wildcard matching.
     */
    public static function matches(string $relative, array $patterns): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');

        foreach ($patterns as $pattern) {
            $pattern = trim(str_replace('\\', '/', (string) $pattern), '/');

            if ($pattern === '') {
                continue;
            }

            if (str_contains($pattern, '*')) {
                if (Str::is($pattern, $relative)) {
                    return true;
                }
            } elseif ($relative === $pattern || str_starts_with($relative, $pattern.'/')) {
                return true;
            }
        }

        return false;
    }
}
