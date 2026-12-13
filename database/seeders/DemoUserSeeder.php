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
use Illuminate\Support\Facades\Hash;

/**
 * Demo logins (roadmap 12) — never run in production. Password for all: Password@123.
 * Privileged roles must still set up 2FA at first login.
 * Seeds 1 Super Admin, 1 Admin, 1 Accountant, and 12 Faculty (incl. HOD).
 */
class DemoUserSeeder extends Seeder
{
    public const PASSWORD = 'Password@123';

    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string}> */
    private const EXTRA_FACULTY = [
        ['faculty2@demo.test', 'Dr. Sneha Kulkarni', 'EMP-DEMO-0005', 'CS', 'Associate Professor'],
        ['faculty3@demo.test', 'Prof. Rohan Dave', 'EMP-DEMO-0006', 'CS', 'Assistant Professor'],
        ['faculty4@demo.test', 'Prof. Meera Pandya', 'EMP-DEMO-0007', 'CS', 'Assistant Professor'],
        ['faculty5@demo.test', 'Dr. Nitin Chauhan', 'EMP-DEMO-0008', 'COM', 'Professor'],
        ['faculty6@demo.test', 'Prof. Kavita Amin', 'EMP-DEMO-0009', 'COM', 'Associate Professor'],
        ['faculty7@demo.test', 'Prof. Harshad Tailor', 'EMP-DEMO-0010', 'COM', 'Assistant Professor'],
        ['faculty8@demo.test', 'Prof. Foram Panchal', 'EMP-DEMO-0011', 'COM', 'Assistant Professor'],
        ['faculty9@demo.test', 'Dr. Jayesh Jadeja', 'EMP-DEMO-0012', 'MGT', 'Professor'],
        ['faculty10@demo.test', 'Prof. Pooja Vaghela', 'EMP-DEMO-0013', 'MGT', 'Associate Professor'],
        ['faculty11@demo.test', 'Prof. Parth Solanki', 'EMP-DEMO-0014', 'MGT', 'Assistant Professor'],
    ];

    public function run(PasswordService $passwords): void
    {
        if (app()->isProduction()) {
            return;
        }

        $depts = [
            'CS' => Department::query()->firstOrCreate(['code' => 'CS'], ['name' => 'Computer Science']),
            'COM' => Department::query()->firstOrCreate(['code' => 'COM'], ['name' => 'Commerce']),
            'MGT' => Department::query()->firstOrCreate(['code' => 'MGT'], ['name' => 'Management']),
        ];
        $passwordHash = Hash::make(self::PASSWORD);

        $make = function (string $email, string $name, string $loginId, RoleName $role) use ($passwords, $passwordHash): User {
            $user = User::query()->firstOrNew(['email' => $email]);

            if (! $user->exists) {
                $user->fill([
                    'name' => $name,
                    'login_id' => $loginId,
                    'password' => $passwordHash,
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
            'employee_code' => 'EMP-DEMO-0003', 'department_id' => $depts['CS']->id, 'designation' => 'Professor', 'status' => EmploymentStatus::Active,
        ]);
        $hod->assignRole(RoleName::Hod->value);
        $depts['CS']->hod_faculty_id = $hodFaculty->id;
        $depts['CS']->save();

        $faculty = $make('faculty@demo.test', 'Demo Faculty', 'EMP-DEMO-0004', RoleName::Faculty);
        Faculty::query()->firstOrCreate(['user_id' => $faculty->id], [
            'employee_code' => 'EMP-DEMO-0004', 'department_id' => $depts['CS']->id, 'designation' => 'Assistant Professor', 'status' => EmploymentStatus::Active,
        ]);

        foreach (self::EXTRA_FACULTY as [$email, $name, $code, $deptCode, $designation]) {
            $user = $make($email, $name, $code, RoleName::Faculty);
            Faculty::query()->firstOrCreate(['user_id' => $user->id], [
                'employee_code' => $code,
                'department_id' => $depts[$deptCode]->id,
                'designation' => $designation,
                'status' => EmploymentStatus::Active,
            ]);
        }
    }
}
