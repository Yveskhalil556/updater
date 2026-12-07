<?php

namespace Yveskhalil556\Updater\Console;

use Illuminate\Console\Command;
use Yveskhalil556\Updater\Support\VersionManager;

class CheckCommand extends Command
{
    protected $signature = 'updater:check';

    protected $description = 'Show the installed version and whether a newer release is available.';

    public function handle(VersionManager $versions): int
    {
        $this->line('Installed version: <info>'.$versions->current().'</info>');

        $source = $versions->source();
        if (! $source) {
            $this->line('No update source configured (uploads only).');

            return self::SUCCESS;
        }

        $this->line('Source: '.$source->label());
        $latest = $versions->latest(fresh: true);

        if ($latest['error']) {
            $this->error($latest['error']);

            return self::FAILURE;
        }

        $release = $latest['release'];

        if ($release && $versions->isNewer($release->version)) {
            $this->line('Available: <comment>'.$release->version.'</comment>. Run `php artisan updater:run` or open /'.trim(config('updater.path'), '/'));
        } else {
            $this->info('Up to date.');
        }

        return self::SUCCESS;
    }
}
