<?php

namespace Yveskhalil556\Updater\Sources;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Yveskhalil556\Updater\Support\Release;

class JsonSource implements UpdateSource
{
    public function label(): string
    {
        return 'Update server · '.parse_url((string) config('updater.json.url'), PHP_URL_HOST);
    }

    public function latest(): ?Release
    {
        $url = config('updater.json.url');

        if (! $url) {
            throw new RuntimeException('Set UPDATER_JSON_URL to the address of your update feed.');
        }

        $data = Http::withHeaders((array) config('updater.json.headers', []))->timeout(20)->get($url)->throw()->json();

        if (! is_array($data)) {
            throw new RuntimeException('The update feed did not return valid JSON.');
        }

        if (empty($data['version']) || empty($data['url'])) {
            throw new RuntimeException('The update feed must return at least "version" and "url".');
        }

        return new Release(
            version: (string) $data['version'],
            url: $data['url'],
            changelog: $data['changelog'] ?? null,
            sha256: $data['sha256'] ?? null,
            publishedAt: $data['published_at'] ?? null,
            headers: (array) config('updater.json.headers', []),
        );
    }
}
