<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\DTOs\StaffData;
use App\Enums\EmploymentStatus;
use App\Enums\UserStatus;
use App\Events\StaffInvited;
use App\Exceptions\Domain\StaffActionNotAllowedException;
use App\Models\Faculty;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Core\NumberSequenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates and updates staff accounts (roadmap 5.3-B). One transaction:
 * user (invited, unusable password) → role → faculty/staff profile with
 * employee code EMP-{YY}-{0001} → StaffInvited (after commit) → invite email.
 */
final class UserProvisioningService
{
    public function __construct(private readonly NumberSequenceService $sequences) {}

    public function createStaff(StaffData $data): User
    {
        if ($data->type->usesFacultyProfile() && $data->departmentId === null) {
            throw new InvalidArgumentException('Faculty must belong to a department.');
        }

        return DB::transaction(function () use ($data): User {
            $code = $this->nextEmployeeCode();

            $user = User::query()->create([
                'name' => $data->name,
                'email' => $data->email,
                'phone' => $data->phone,
                'login_id' => $code,
                'password' => Str::random(64), // unusable until the invite is accepted
                'status' => UserStatus::Invited,
                'must_change_password' => false,
            ]);

            $user->assignRole($data->type->role()->value);

            if ($data->type->usesFacultyProfile()) {
                Faculty::query()->create([
                    'user_id' => $user->id,
                    'employee_code' => $code,
                    'department_id' => $data->departmentId,
                    'designation' => $data->designation,
                    'qualification' => $data->qualification,
                    'experience_years' => $data->experienceYears,
                    'joining_date' => $data->joiningDate,
                    'status' => EmploymentStatus::Active,
                ]);
            } else {
                StaffProfile::query()->create([
                    'user_id' => $user->id,
                    'employee_code' => $code,
                    'designation' => $data->designation,
                    'joining_date' => $data->joiningDate,
                ]);
            }

            StaffInvited::dispatch($user);

            return $user;
        });
    }

    /**
     * Update contact + profile details. The staff type and employee code never change.
     * $departmentId is applied only when given (department move is Admin-only, checked by the Policy).
     */
    public function updateStaff(User $user, StaffData $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $user->fill([
                'name' => $data->name,
                'email' => $data->email,
                'phone' => $data->phone,
            ]);

            if ($user->isDirty('email')) {
                // A new address must be proven again (via the next invite / reset link).
                $user->email_verified_at = null;
            }

            $user->save();

            $user->loadMissing(['faculty', 'staffProfile']);

            if ($user->faculty !== null) {
                $user->faculty->fill([
                    'designation' => $data->designation,
                    'qualification' => $data->qualification,
                    'experience_years' => $data->experienceYears,
                    'joining_date' => $data->joiningDate,
                ]);

                if ($data->departmentId !== null && $data->departmentId !== $user->faculty->department_id) {
                    if ($user->headedDepartmentId() !== null) {
                        throw new StaffActionNotAllowedException('An HOD cannot be moved to another department. Assign a new HOD first.');
                    }

                    $user->faculty->department_id = $data->departmentId;
                }

                $user->faculty->save();
            } elseif ($user->staffProfile !== null) {
                $user->staffProfile->fill([
                    'designation' => $data->designation,
                    'joining_date' => $data->joiningDate,
                ])->save();
            }

            return $user;
        });
    }

    private function nextEmployeeCode(): string
    {
        $prefix = (string) config('erp.staff.employee_code_prefix', 'EMP');

        return $this->sequences->nextFormatted(
            (string) config('erp.staff.employee_code_key', 'employee'),
            $prefix.'-'.now()->format('y'),
        );
    }
}
