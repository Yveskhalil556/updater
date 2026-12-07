<?php

namespace Yveskhalil556\Updater\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Safety copy of the database before an update. Returns a description of
 * what was written.
 */
class DatabaseBackup
{
    public function create(string $dir): string
    {
        $name = config('database.default');
        $config = config("database.connections.$name");

        return match ($config['driver'] ?? null) {
            'sqlite' => $this->sqlite($config, $dir),
            'mysql', 'mariadb' => $this->mysql($config, $dir),
            'pgsql' => $this->pgsql($config, $dir),
            default => throw new RuntimeException('Database backups are not supported for the "'.($config['driver'] ?? '?').'" driver.'),
        };
    }

    protected function sqlite(array $config, string $dir): string
    {
        $file = $config['database'];

        if ($file === ':memory:' || ! is_file($file)) {
            throw new RuntimeException('SQLite database file not found.');
        }

        $target = $dir.'/database.sqlite';
        copy($file, $target);

        return 'SQLite file copied ('.$this->size($target).').';
    }

    protected function mysql(array $config, string $dir): string
    {
        $target = $dir.'/database.sql';
        $binary = config('updater.mysqldump_path', 'mysqldump');

        $command = [
            $binary, '--single-transaction', '--routines', '--no-tablespaces',
            '--host='.($config['host'] ?? '127.0.0.1'), '--port='.($config['port'] ?? 3306),
            '--user='.($config['username'] ?? ''), '--result-file='.$target, $config['database'],
        ];

        try {
            $result = Process::timeout(600)
                ->env(['MYSQL_PWD' => (string) ($config['password'] ?? '')])
                ->run($command);

            if ($result->successful() && is_file($target) && filesize($target) > 0) {
                return 'mysqldump written ('.$this->size($target).').';
            }
        } catch (\Throwable) {
            // mysqldump not installed: fall through to the PHP dumper.
        }

        // No mysqldump on this server (common on shared hosting): dump with PHP.
        $this->phpDump($target);

        return 'Database dumped with the built-in dumper ('.$this->size($target).').';
    }

    protected function pgsql(array $config, string $dir): string
    {
        $target = $dir.'/database.sql';

        $result = Process::timeout(600)
            ->env(['PGPASSWORD' => (string) ($config['password'] ?? '')])
            ->run([
                config('updater.pg_dump_path', 'pg_dump'),
                '--host='.($config['host'] ?? '127.0.0.1'), '--port='.($config['port'] ?? 5432),
                '--username='.($config['username'] ?? ''), '--file='.$target, $config['database'],
            ]);

        if (! $result->successful()) {
            throw new RuntimeException('pg_dump failed: '.trim($result->errorOutput() ?: $result->output()));
        }

        return 'pg_dump written ('.$this->size($target).').';
    }

    /** Plain SQL dump for MySQL/MariaDB without external tools. */
    protected function phpDump(string $target): void
    {
        $db = DB::connection();
        $pdo = $db->getPdo();
        $out = fopen($target, 'w');

        fwrite($out, "-- Updater backup ".now()->toDateTimeString()."\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        foreach ($db->select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $row) {
            $table = array_values((array) $row)[0];
            $create = array_values((array) $db->selectOne("SHOW CREATE TABLE `$table`"))[1];

            fwrite($out, "DROP TABLE IF EXISTS `$table`;\n$create;\n\n");

            $db->table($table)->orderByRaw('1')->chunk(500, function ($rows) use ($out, $pdo, $table) {
                $values = [];
                foreach ($rows as $r) {
                    $values[] = '('.implode(',', array_map(
                        fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v),
                        (array) $r
                    )).')';
                }
                $columns = '`'.implode('`,`', array_keys((array) $rows->first())).'`';
                fwrite($out, "INSERT INTO `$table` ($columns) VALUES\n".implode(",\n", $values).";\n");
            });

            fwrite($out, "\n");
        }

        fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($out);
    }

    protected function size(string $file): string
    {
        $bytes = (int) @filesize($file);

        return $bytes > 1048576 ? round($bytes / 1048576, 1).' MB' : max(1, round($bytes / 1024)).' KB';
    }
}
