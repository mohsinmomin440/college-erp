<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Exceptions\Domain\StaffActionNotAllowedException;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Promote a faculty member to HOD of their own department (roadmap 5.1):
 * hod role + departments.hod_faculty_id. The previous HOD loses the role.
 */
final class AssignHodAction
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function execute(User $user, User $actor): Department
    {
        $user->loadMissing('faculty');
        $faculty = $user->faculty;

        if ($faculty === null) {
            throw new StaffActionNotAllowedException('Only faculty members can be made HOD.');
        }

        if ($user->status !== UserStatus::Active) {
            throw new StaffActionNotAllowedException('Only active faculty can be made HOD.');
        }

        $department = DB::transaction(function () use ($faculty, $user, $actor): Department {
            $department = Department::query()->whereKey($faculty->department_id)->lockForUpdate()->firstOrFail();

            if ($department->hod_faculty_id === $faculty->id) {
                return $department;
            }

            $previous = $department->hod_faculty_id !== null
                ? Faculty::query()->with('user')->find($department->hod_faculty_id)
                : null;

            $department->hod_faculty_id = $faculty->id;
            $department->save();

            $previous?->user?->removeRole(RoleName::Hod->value);
            $user->assignRole(RoleName::Hod->value);
            $user->forgetHeadedDepartment();

            activity('audit')->causedBy($actor)->performedOn($department)->event('hod_assigned')
                ->withProperties(['faculty_id' => $faculty->id, 'previous_faculty_id' => $previous?->id])
                ->log('HOD assigned');

            return $department;
        });

        $this->registrar->forgetCachedPermissions();

        return $department;
    }
}
