<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EmploymentStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\Auth\PasswordService;
use Illuminate\Database\Seeder;

/**
 * Demo logins (roadmap 12) — never run in production. Password for all: Password@123.
 * Privileged roles must still set up 2FA at first login.
 */
class DemoUserSeeder extends Seeder
{
    public const PASSWORD = 'Password@123';

    public function run(PasswordService $passwords): void
    {
        if (app()->isProduction()) {
            return;
        }

        $cs = Department::query()->firstOrCreate(['code' => 'CS'], ['name' => 'Computer Science']);

        $make = function (string $email, string $name, string $loginId, RoleName $role) use ($passwords): User {
            $user = User::query()->firstOrNew(['email' => $email]);

            if (! $user->exists) {
                $user->fill([
                    'name' => $name,
                    'login_id' => $loginId,
                    'password' => self::PASSWORD,
                    'status' => UserStatus::Active,
                    'must_change_password' => false,
                ]);
                $user->email_verified_at = now();
                $user->save();
                $passwords->remember($user);
            }

            $user->assignRole($role->value);

            return $user;
        };

        $make('superadmin@demo.test', 'Super Admin', 'superadmin@demo.test', RoleName::SuperAdmin);

        $admin = $make('admin@demo.test', 'Office Admin', 'EMP-DEMO-0001', RoleName::Admin);
        StaffProfile::query()->firstOrCreate(['user_id' => $admin->id], ['employee_code' => 'EMP-DEMO-0001', 'designation' => 'Principal']);

        $accountant = $make('accountant@demo.test', 'Demo Accountant', 'EMP-DEMO-0002', RoleName::Accountant);
        StaffProfile::query()->firstOrCreate(['user_id' => $accountant->id], ['employee_code' => 'EMP-DEMO-0002', 'designation' => 'Accountant']);

        $hod = $make('hod@demo.test', 'Demo HOD', 'EMP-DEMO-0003', RoleName::Faculty);
        $hodFaculty = Faculty::query()->firstOrCreate(['user_id' => $hod->id], [
            'employee_code' => 'EMP-DEMO-0003', 'department_id' => $cs->id, 'designation' => 'Professor', 'status' => EmploymentStatus::Active,
        ]);
        $hod->assignRole(RoleName::Hod->value);
        $cs->hod_faculty_id = $hodFaculty->id;
        $cs->save();

        $faculty = $make('faculty@demo.test', 'Demo Faculty', 'EMP-DEMO-0004', RoleName::Faculty);
        Faculty::query()->firstOrCreate(['user_id' => $faculty->id], [
            'employee_code' => 'EMP-DEMO-0004', 'department_id' => $cs->id, 'designation' => 'Assistant Professor', 'status' => EmploymentStatus::Active,
        ]);
    }
}
