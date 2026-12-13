<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Creates a gzipped MySQL backup on the private local disk and retains the latest 14 backups (Module 16).
 */
final class BackupDatabaseCommand extends Command
{
    protected $signature = 'erp:backup {--keep= : Number of latest backups to keep}';

    protected $description = 'Dump the MySQL database to storage/app/private/backups as .sql.gz and prune older backups';

    public function handle(): int
    {
        $connection = (string) config('database.default');
        $dbConfig = config("database.connections.{$connection}");

        if (! is_array($dbConfig) || ! in_array((string) ($dbConfig['driver'] ?? ''), ['mysql', 'mariadb'], true)) {
            $this->error("Unsupported database driver [{$connection}] for erp:backup.");

            return self::FAILURE;
        }

        $binary = (string) config('erp.backup.mysqldump_path', 'mysqldump');
        $keep = max(1, (int) ($this->option('keep') ?: config('erp.backup.keep_days', 14)));
        $database = (string) ($dbConfig['database'] ?? '');
        $host = (string) ($dbConfig['host'] ?? '127.0.0.1');
        $port = (string) ($dbConfig['port'] ?? '3306');
        $username = (string) ($dbConfig['username'] ?? 'root');
        $password = (string) ($dbConfig['password'] ?? '');

        if ($database === '') {
            $this->error('Database name is not configured.');

            return self::FAILURE;
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory('backups');
        $baseName = $database.'-'.now()->format('Y-m-d_His');
        $path = 'backups/'.$baseName.'.sql.gz';
        $suffix = 1;

        while ($disk->exists($path)) {
            $suffix++;
            $path = 'backups/'.$baseName.'-'.$suffix.'.sql.gz';
        }

        // Stream the dump straight into a gzip file so memory stays flat whatever the database size.
        $target = $disk->path($path);
        $partial = $target.'.part';
        $gz = gzopen($partial, 'wb9');

        if ($gz === false) {
            $this->error('Could not open the backup file for writing.');

            return self::FAILURE;
        }

        $bytes = 0;

        try {
            $result = Process::env(['MYSQL_PWD' => $password])
                ->timeout(300)
                ->start([
                    $binary,
                    '--single-transaction',
                    '--quick',
                    '--host='.$host,
                    '--port='.$port,
                    '--user='.$username,
                    $database,
                ], function (string $type, string $chunk) use ($gz, &$bytes): void {
                    if ($type === 'out') {
                        gzwrite($gz, $chunk);
                        $bytes += strlen($chunk);
                    }
                })
                ->wait();
        } catch (Throwable $e) {
            $this->discard($gz, $partial);
            $this->error('Could not execute mysqldump: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $result->successful()) {
            $this->discard($gz, $partial);
            $err = trim($result->errorOutput());
            $this->error('mysqldump failed'.($err !== '' ? ': '.$err : ' (exit code '.$result->exitCode().').'));

            return self::FAILURE;
        }

        if ($bytes === 0) {
            $this->discard($gz, $partial);
            $this->error('mysqldump returned empty output; backup aborted.');

            return self::FAILURE;
        }

        if (! gzclose($gz) || ! rename($partial, $target)) {
            @unlink($partial);
            $this->error('Failed to write the compressed backup.');

            return self::FAILURE;
        }

        $pruned = $this->pruneOldBackups($keep);

        $this->info("Backup written to {$path}. Pruned {$pruned} old backup(s).");

        return self::SUCCESS;
    }

    /** @param resource $gz */
    private function discard($gz, string $partial): void
    {
        gzclose($gz);
        @unlink($partial);
    }

    private function pruneOldBackups(int $keep): int
    {
        $disk = Storage::disk('local');
        $files = array_values(array_filter(
            $disk->files('backups'),
            static fn (string $file): bool => str_ends_with($file, '.sql.gz'),
        ));

        usort($files, static function (string $a, string $b) use ($disk): int {
            $cmp = $disk->lastModified($b) <=> $disk->lastModified($a);

            return $cmp !== 0 ? $cmp : strcmp($b, $a);
        });

        $toDelete = array_slice($files, $keep);

        foreach ($toDelete as $oldFile) {
            $disk->delete($oldFile);
        }

        return count($toDelete);
    }
}
