<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;

/**
 * Builds the sidebar from config/navigation.php, keeping only items whose
 * route exists, whose environment matches and that the user's *active role*
 * may access (roadmap 5.1: the active role drives the sidebar).
 */
final class Navigation
{
    /**
     * @return list<array{group: string|null, items: list<array{label: string, route: string, icon: string, active: bool}>}>
     */
    public function for(?Authenticatable $user): array
    {
        /** @var list<array{group: string|null, items: list<array<string, mixed>>}> $config */
        $config = config('navigation', []);
        $groups = [];

        foreach ($config as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                if (! $this->visible($item, $user)) {
                    continue;
                }

                $route = (string) $item['route'];
                /** @var list<string> $patterns */
                $patterns = (array) ($item['match'] ?? [$route, $route.'.*']);
                $items[] = [
                    'label' => __((string) $item['label']),
                    'route' => $route,
                    'icon' => (string) ($item['icon'] ?? 'dot'),
                    'active' => request()->routeIs(...$patterns),
                ];
            }

            if ($items !== []) {
                $groupName = $group['group'] !== null ? __($group['group']) : null;
                $groups[] = ['group' => $groupName, 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function visible(array $item, ?Authenticatable $user): bool
    {
        if (! Route::has((string) $item['route'])) {
            return false;
        }

        if (isset($item['env']) && ! app()->environment((array) $item['env'])) {
            return false;
        }

        // Optional `roles`: only for these active roles (e.g. "My children" for parents).
        if (isset($item['roles']) && (! $user instanceof User || ! in_array(app(ActiveRole::class)->name($user), (array) $item['roles'], true))) {
            return false;
        }

        $permission = $item['permission'] ?? null;

        if ($permission === null) {
            return true;
        }

        if ($user instanceof User) {
            return app(ActiveRole::class)->allows($user, (string) $permission);
        }

        return $user instanceof Authorizable && $user->can((string) $permission);
    }
}
