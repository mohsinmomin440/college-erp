<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\StaffProfile;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests hit the MySQL test database (college_erp_test, see phpunit.xml)
| and are wrapped in RefreshDatabase. Unit tests boot the app (for config) but
| must not touch the database.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

/*
| Helpers for account/role tests. Call seedRoles() first (beforeEach).
*/

function seedRoles(): void
{
    test()->seed(RolePermissionSeeder::class);
}

/** An active user with $role (privileged roles get 2FA so the 2fa middleware lets them through). */
function userWithRole(RoleName $role, array $attributes = []): User
{
    $user = User::factory()->role($role)->create($attributes);

    if (in_array($role, [RoleName::Admin, RoleName::Accountant, RoleName::SuperAdmin], true)) {
        StaffProfile::factory()->create(['user_id' => $user->id]);
    }

    return $user->fresh();
}

function facultyIn(?Department $department = null, array $userAttributes = []): User
{
    $user = User::factory()->role(RoleName::Faculty)->create($userAttributes);
    Faculty::factory()->create(['user_id' => $user->id, 'department_id' => ($department ?? Department::factory()->create())->id]);

    return $user->fresh();
}

function hodOf(Department $department): User
{
    $user = facultyIn($department);
    $user->assignRole(RoleName::Hod->value);
    $department->forceFill(['hod_faculty_id' => $user->faculty()->value('id')])->save();

    return $user->fresh();
}
