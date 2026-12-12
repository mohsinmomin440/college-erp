<?php

declare(strict_types=1);

namespace App\Services\System;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Operational health telemetry for Super Admins (Module 16, /system/health).
 */
final class SystemHealthService
{
    public const HEARTBEAT_CACHE_KEY = 'system.scheduler.last_run_at';

    public const STALE_AFTER_MINUTES = 5;

    public function recordHeartbeat(): void
    {
        Cache::forever(self::HEARTBEAT_CACHE_KEY, now()->toIso8601String());
    }

    /**
     * @return array{
     *     database: array{ok: bool, driver: string, database: string, error: ?string},
     *     queue: array{driver: string, pending: int, oldest_age_seconds: ?int, failed: int},
     *     scheduler: array{last_run_at: ?Carbon, stale: bool, age_minutes: ?int},
     *     storage: array{disk: string, path: string, free_bytes: ?int, total_bytes: ?int, used_percent: ?float, backups_count: int},
     *     environment: array{app_env: string, app_debug: bool, debug_warning: bool, mail_driver: string, cache_store: string, php_version: string, laravel_version: string, app_version: string},
     * }
     */
    public function summary(): array
    {
        return [
            'database' => $this->databaseStatus(),
            'queue' => $this->queueStatus(),
            'scheduler' => $this->schedulerStatus(),
            'storage' => $this->storageStatus(),
            'environment' => $this->environmentStatus(),
        ];
    }

    /**
     * @return Collection<int, array{id: int, uuid: string, connection: string, queue: string, job_name: string, error_summary: string, failed_at: string}>
     */
    public function failedJobs(int $limit = 25): Collection
    {
        return DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(static function (object $row): array {
                $decoded = json_decode((string) $row->payload, true);
                $displayName = is_array($decoded) && is_string($decoded['displayName'] ?? null)
                    ? $decoded['displayName']
                    : 'Unknown Job';
                $firstLine = Str::before(trim((string) $row->exception), "\n");

                return [
                    'id' => (int) $row->id,
                    'uuid' => (string) $row->uuid,
                    'connection' => (string) $row->connection,
                    'queue' => (string) $row->queue,
                    'job_name' => $displayName,
                    'error_summary' => Str::limit($firstLine, 160),
                    'failed_at' => (string) $row->failed_at,
                ];
            });
    }

    public function retryFailedJob(string $uuid): bool
    {
        if (! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            return false;
        }

        return Artisan::call('queue:retry', ['id' => [$uuid]]) === 0;
    }

    public function forgetFailedJob(string $uuid): bool
    {
        if (! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            return false;
        }

        return Artisan::call('queue:forget', ['id' => $uuid]) === 0;
    }

    /** @return array{ok: bool, driver: string, database: string, error: ?string} */
    private function databaseStatus(): array
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        try {
            DB::connection()->select('SELECT 1');

            return [
                'ok' => true,
                'driver' => $connection,
                'database' => $database,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'driver' => $connection,
                'database' => $database,
                'error' => $e->getMessage(),
            ];
        }
    }

    /** @return array{driver: string, pending: int, oldest_age_seconds: ?int, failed: int} */
    private function queueStatus(): array
    {
        $pending = (int) DB::table('jobs')->count();
        $oldestCreated = DB::table('jobs')->min('created_at');
        $oldestAge = is_numeric($oldestCreated) ? max(0, now()->timestamp - (int) $oldestCreated) : null;
        $failed = (int) DB::table('failed_jobs')->count();

        return [
            'driver' => (string) config('queue.default'),
            'pending' => $pending,
            'oldest_age_seconds' => $oldestAge,
            'failed' => $failed,
        ];
    }

    /** @return array{last_run_at: ?Carbon, stale: bool, age_minutes: ?int} */
    private function schedulerStatus(): array
    {
        $raw = Cache::get(self::HEARTBEAT_CACHE_KEY);
        $lastRun = is_string($raw) && $raw !== '' ? Carbon::parse($raw) : null;

        if ($lastRun === null) {
            return [
                'last_run_at' => null,
                'stale' => true,
                'age_minutes' => null,
            ];
        }

        $ageMinutes = (int) $lastRun->diffInMinutes(now(), true);

        return [
            'last_run_at' => $lastRun,
            'stale' => $lastRun->lt(now()->subMinutes(self::STALE_AFTER_MINUTES)),
            'age_minutes' => $ageMinutes,
        ];
    }

    /** @return array{disk: string, path: string, free_bytes: ?int, total_bytes: ?int, used_percent: ?float, backups_count: int} */
    private function storageStatus(): array
    {
        $disk = Storage::disk('local');
        $path = $disk->path('');

        if (! is_dir($path)) {
            @mkdir($path, 0755, true);
        }

        $free = is_dir($path) ? @disk_free_space($path) : false;
        $total = is_dir($path) ? @disk_total_space($path) : false;

        $freeBytes = is_numeric($free) ? (int) $free : null;
        $totalBytes = is_numeric($total) && (int) $total > 0 ? (int) $total : null;
        $usedPercent = ($freeBytes !== null && $totalBytes !== null)
            ? round((($totalBytes - $freeBytes) / $totalBytes) * 100, 1)
            : null;

        $backupsCount = $disk->exists('backups') ? count($disk->files('backups')) : 0;

        return [
            'disk' => 'local',
            'path' => $path,
            'free_bytes' => $freeBytes,
            'total_bytes' => $totalBytes,
            'used_percent' => $usedPercent,
            'backups_count' => $backupsCount,
        ];
    }

    /** @return array{app_env: string, app_debug: bool, debug_warning: bool, mail_driver: string, cache_store: string, php_version: string, laravel_version: string, app_version: string} */
    private function environmentStatus(): array
    {
        $appEnv = (string) config('app.env');
        $appDebug = (bool) config('app.debug');

        return [
            'app_env' => $appEnv,
            'app_debug' => $appDebug,
            'debug_warning' => app()->isProduction() && $appDebug,
            'mail_driver' => (string) config('mail.default'),
            'cache_store' => (string) config('cache.default'),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'app_version' => $this->gitRevision(),
        ];
    }

    private function gitRevision(): string
    {
        try {
            $result = Process::path(base_path())->timeout(3)->run(['git', 'rev-parse', '--short', 'HEAD']);

            return $result->successful() && trim($result->output()) !== ''
                ? trim($result->output())
                : 'n/a';
        } catch (Throwable) {
            return 'n/a';
        }
    }
}
