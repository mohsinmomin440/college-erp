<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\HallTicket;
use App\Models\User;

/**
 * Hall tickets: Admin/HOD view by exam scope; Admin overrides blocked tickets;
 * students/parents view and download only their own issued tickets.
 */
final class HallTicketPolicy
{
    public function view(User $actor, HallTicket $ticket): bool
    {
        if ($actor->can('exams.manage')) {
            if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
                return true;
            }

            $departmentId = (int) $ticket->exam()->firstOrFail()->semester()->firstOrFail()->course()->value('department_id');

            return in_array($departmentId, TimetablePolicy::hodDepartmentIds($actor), true);
        }

        if (! $actor->can('exams.view')) {
            return false;
        }

        $student = $ticket->student()->first();

        if ($student === null) {
            return false;
        }

        if ($student->user_id === $actor->id) {
            return true;
        }

        return $student->guardians()->where('guardians.user_id', $actor->id)->exists();
    }

    public function download(User $actor, HallTicket $ticket): bool
    {
        return $ticket->isIssued() && $this->view($actor, $ticket);
    }

    public function override(User $actor, HallTicket $ticket): bool
    {
        return $actor->can('exams.manage')
            && $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
    }
}
