<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Defaults for HasDependents master data with an is_active flag:
 * scopeActive() for option lists, and no extra blockers.
 */
trait IsMasterData
{
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_active'), true);
    }

    public function deletionBlocker(): ?string
    {
        return null;
    }

    public function deactivationBlocker(): ?string
    {
        return null;
    }
}
