<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Result;
use App\Models\User;

/**
 * Results & Marksheet PDF (Phase 5B §4.7–4.8):
 * - view: Result::visibleTo (unpublished/withheld never visible to students/parents)
 * - downloadMarksheet: published & not withheld + visibleTo
 * - withhold: Admin only (results.publish)
 */
final class ResultPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('results.view');
    }

    public function view(User $actor, Result $result): bool
    {
        return $actor->can('results.view')
            && Result::query()->visibleTo($actor)->whereKey($result->getKey())->exists();
    }

    public function downloadMarksheet(User $actor, Result $result): bool
    {
        return $result->isPublishedAndVisible() && $this->view($actor, $result);
    }

    public function withhold(User $actor, Result $result): bool
    {
        return $actor->can('results.publish')
            && $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
    }
}
