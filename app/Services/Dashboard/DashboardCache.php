<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use Illuminate\Support\Facades\Cache;

/**
 * Versioned dashboard cache key coordination & invalidation (Phase 7C).
 * Works across array, file, database, and redis cache stores without tags.
 * Never caches per-student or personal data (only Admin/HOD/Accountant aggregates).
 */
final class DashboardCache
{
    public static function version(string $scope): int
    {
        return (int) Cache::get(self::versionKey($scope), 1);
    }

    public static function invalidate(string ...$scopes): void
    {
        $targets = $scopes === [] ? ['admin', 'hod', 'accountant'] : array_unique($scopes);

        foreach ($targets as $scope) {
            $next = self::version($scope) + 1;
            Cache::forever(self::versionKey($scope), $next);
        }
    }

    private static function versionKey(string $scope): string
    {
        return 'dashboard.cache_version.'.$scope;
    }
}
