<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Admission;
use App\Models\User;

/** Admissions are reviewed and approved by Admin / Super Admin (admissions.approve). */
final class AdmissionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('admissions.approve');
    }

    public function view(User $actor, Admission $admission): bool
    {
        return $actor->can('admissions.approve');
    }

    public function review(User $actor, Admission $admission): bool
    {
        return $actor->can('admissions.approve') && ! $admission->status->isFinal();
    }

    public function approve(User $actor, Admission $admission): bool
    {
        return $actor->can('admissions.approve');
    }
}
