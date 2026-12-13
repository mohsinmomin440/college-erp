<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Shared student/parent API ownership check:
 * Requires `student:read` or `parent:read` token ability plus existing Policy/visibleTo;
 * returns 404 for records outside the user's scope or faculty tokens (Phase 7A §3.1 / §3.3).
 */
trait AuthorizesApiStudent
{
    protected function apiUser(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    protected function authorizeStudentScope(
        Request $request,
        Student $student,
        ?string $policyAbility = null,
        mixed $policyArguments = null,
    ): User {
        $user = $this->apiUser($request);

        if (! $user->tokenCan('student:read') && ! $user->tokenCan('parent:read')) {
            abort(404);
        }

        if (Gate::forUser($user)->denies('view', $student)) {
            abort(404);
        }

        if ($policyAbility !== null && Gate::forUser($user)->denies($policyAbility, $policyArguments ?? $student)) {
            abort(404);
        }

        return $user;
    }
}
