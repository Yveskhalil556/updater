<?php

namespace Yveskhalil556\Updater\Console;

use Illuminate\Console\Command;
use Yveskhalil556\Updater\Support\UpdateRunner;
use Yveskhalil556\Updater\Support\UpdateState;
use Yveskhalil556\Updater\Support\VersionManager;

class RollbackCommand extends Command
{
    protected $signature = 'updater:rollback
        {--backup= : Restore the files of this backup (folder name in storage/updater/backups) instead of the unfinished update}';

    protected $description = 'Undo an unfinished update, or restore the files of an earlier backup.';

    public function handle(UpdateRunner $runner, UpdateState $state, VersionManager $versions): int
    {
        if ($backup = $this->option('backup')) {
            $dir = $state->dir('backups/'.basename($backup));

            if (! is_file($dir.'/manifest.json')) {
                $this->error("No backup named {$backup}. Available: ".implode(', ', array_map('basename', glob($state->dir('backups/*'), GLOB_ONLYDIR) ?: [])));

                return self::FAILURE;
            }

            $manifest = json_decode((string) file_get_contents($dir.'/manifest.json'), true);

            if (! $this->confirm("Restore the files of version {$manifest['from']} (backup taken before updating to {$manifest['to']})? Database changes are not undone.", false)) {
                return self::FAILURE;
            }

            [$restored, $removed] = $runner->restoreFiles($dir);
            $versions->writeVersion($manifest['from']);
            $this->info("Restored {$restored} files and removed {$removed}. Version is {$manifest['from']} again.");
            $this->line('If the update changed the database, restore it from '.$dir);

            return self::SUCCESS;
        }

        if (! $state->exists()) {
            $this->info('No unfinished update. Use --backup=<name> to restore an older backup.');

            return self::SUCCESS;
        }

        $result = $runner->rollback('Rolled back from the command line.');
        $this->line($result['output']);

        return $result['status'] === 'done' ? self::SUCCESS : self::FAILURE;
    }
}
