<?php

namespace Yveskhalil556\Updater\Support;

/**
 * The update in progress, kept in storage/updater/state.json so it survives
 * across the step requests (and the code being replaced halfway).
 */
class UpdateState
{
    public function exists(): bool
    {
        return is_file($this->file());
    }

    public function get(?string $key = null, mixed $default = null): mixed
    {
        $state = $this->exists() ? (json_decode((string) file_get_contents($this->file()), true) ?: []) : [];

        return $key === null ? $state : data_get($state, $key, $default);
    }

    public function put(array $values): void
    {
        $state = array_replace_recursive($this->get(), $values);
        @mkdir(dirname($this->file()), 0755, true);
        file_put_contents($this->file(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function setStep(string $step, string $status): void
    {
        $this->put(['steps' => [$step => $status]]);
    }

    public function stepStatus(string $step): ?string
    {
        return $this->get("steps.$step");
    }

    /** Has anything been changed in the app itself yet? */
    public function touchedApp(): bool
    {
        foreach (['maintenance', 'files', 'migrate'] as $step) {
            if (in_array($this->stepStatus($step), ['done', 'running', 'failed'], true)) {
                return true;
            }
        }

        return false;
    }

    public function clear(): void
    {
        @unlink($this->file());
    }

    public function dir(string $path = ''): string
    {
        return storage_path('updater'.($path !== '' ? '/'.ltrim($path, '/') : ''));
    }

    protected function file(): string
    {
        return $this->dir('state.json');
    }
}
