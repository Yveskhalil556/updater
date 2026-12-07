<?php

namespace Yveskhalil556\Updater\Console;

use Illuminate\Console\Command;
use Yveskhalil556\Updater\Support\UpdateRunner;
use Yveskhalil556\Updater\Support\VersionManager;

class RunCommand extends Command
{
    protected $signature = 'updater:run
        {--zip= : Install this release zip instead of checking the update source}
        {--release-version= : Version of the zip when it has no VERSION file}
        {--force : Do not ask for confirmation}';

    protected $description = 'Update the app to the newest release (or a given zip), with backup and automatic rollback.';

    public function handle(UpdateRunner $runner, VersionManager $versions): int
    {
        try {
            $state = $this->option('zip')
                ? $runner->prepareZip($this->option('zip'), $this->option('release-version'))
                : $runner->prepareRemote();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $versions->isNewer($state['to'])) {
            $runner->discardRun();
            $this->error("Version {$state['to']} is not newer than the installed {$versions->current()}.");

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Update {$state['from']} → {$state['to']}?", true)) {
            $runner->discardRun();

            return self::FAILURE;
        }

        foreach ($runner->steps() as $key => $step) {
            $this->line("<fg=blue>›</> {$step['label']} <fg=gray>({$step['command']})</>");
            $result = $runner->run($key);

            $color = ['done' => 'green', 'skipped' => 'gray', 'warning' => 'yellow', 'failed' => 'red'][$result['status']] ?? 'white';
            foreach (preg_split('/\R/', trim($result['output'])) as $line) {
                $this->line("    <fg={$color}>{$line}</>");
            }

            if ($result['status'] === 'failed') {
                $this->error('Update failed: rolling back…');
                $rollback = $runner->rollback($step['label'].': '.strtok($result['output'], "\n"));
                $this->line($rollback['output']);

                return self::FAILURE;
            }
        }

        $this->info("Updated to {$state['to']}.");

        return self::SUCCESS;
    }
}
