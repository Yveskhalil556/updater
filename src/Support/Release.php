<?php

namespace Yveskhalil556\Updater\Support;

/**
 * A version that can be installed.
 */
class Release
{
    public function __construct(
        public string $version,
        public ?string $url = null,
        public ?string $changelog = null,
        public ?string $sha256 = null,
        public ?string $publishedAt = null,
        public array $headers = [],
    ) {
        $this->version = VersionManager::normalize($version);
    }

    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'url' => $this->url,
            'changelog' => $this->changelog,
            'sha256' => $this->sha256,
            'published_at' => $this->publishedAt,
        ];
    }
}
