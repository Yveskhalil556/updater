<?php

namespace Yveskhalil556\Updater\Sources;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Yveskhalil556\Updater\Support\Release;

class GitHubSource implements UpdateSource
{
    public function label(): string
    {
        return 'GitHub · '.config('updater.github.repository');
    }

    public function latest(): ?Release
    {
        $repo = trim((string) config('updater.github.repository'), '/');

        if ($repo === '') {
            throw new RuntimeException('Set UPDATER_GITHUB_REPOSITORY (e.g. "your-name/your-app") to check GitHub releases.');
        }

        $response = $this->client()->get("https://api.github.com/repos/{$repo}/releases", ['per_page' => 20]);

        if ($response->status() === 404) {
            throw new RuntimeException("GitHub repository {$repo} not found (or it is private and no token is set).");
        }

        $response->throw();

        $release = collect($response->json())
            ->reject(fn ($r) => $r['draft'] ?? false)
            ->reject(fn ($r) => ($r['prerelease'] ?? false) && ! config('updater.github.prereleases'))
            ->first();

        if (! $release) {
            return null;
        }

        $pattern = config('updater.github.asset', '*.zip');
        $asset = collect($release['assets'] ?? [])->first(fn ($a) => Str::is($pattern, $a['name']));

        // Assets must be fetched through the API URL with this Accept header
        // so private repositories work with a token.
        $url = $asset ? $asset['url'] : $release['zipball_url'];
        $headers = $asset ? ['Accept' => 'application/octet-stream'] : [];

        return new Release(
            version: $release['tag_name'],
            url: $url,
            changelog: $release['body'] ?? null,
            publishedAt: $release['published_at'] ?? null,
            headers: array_merge($this->authHeaders(), $headers),
        );
    }

    protected function client()
    {
        return Http::withHeaders(array_merge(['Accept' => 'application/vnd.github+json'], $this->authHeaders()))->timeout(20);
    }

    protected function authHeaders(): array
    {
        $token = config('updater.github.token');

        return $token ? ['Authorization' => 'Bearer '.$token] : [];
    }
}
