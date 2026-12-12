<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Result;
use App\Models\RevaluationRequest;
use App\Models\User;

/**
 * Revaluation (Phase 5C §5.1):
 * - create: student (own published result) or linked parent
 * - decide: Admin or HOD of the subject's department
 */
final class RevaluationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['exams.manage', 'marks.verify', 'results.view']);
    }

    public function view(User $actor, RevaluationRequest $request): bool
    {
        return $this->viewAny($actor)
            && RevaluationRequest::query()->visibleTo($actor)->whereKey($request->getKey())->exists();
    }

    public function create(User $actor, Result $result): bool
    {
        if (! $actor->can('results.view') || ! $result->isPublishedAndVisible()) {
            return false;
        }

        $student = $result->student()->first();

        if ($student === null) {
            return false;
        }

        if ($student->user_id === $actor->id) {
            return true;
        }

        return $student->guardians()->where('guardians.user_id', $actor->id)->exists();
    }

    public function decide(User $actor, RevaluationRequest $request): bool
    {
        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]) && $actor->can('exams.manage')) {
            return true;
        }

        if (! $actor->can('marks.verify')) {
            return false;
        }

        $departmentId = (int) $request->subject()->firstOrFail()->course()->value('department_id');

        return in_array($departmentId, TimetablePolicy::hodDepartmentIds($actor), true);
    }
}
