<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Support\Authorization\PermissionMatrix;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('seeds every role and permission and is idempotent', function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(RolePermissionSeeder::class);

    expect(Role::query()->pluck('name')->sort()->values()->all())->toEqual(collect(RoleName::values())->sort()->values()->all())
        ->and(Permission::query()->count())->toBe(count(PermissionMatrix::all()));
});

it('applies the 5.4 matrix', function () {
    $this->seed(RolePermissionSeeder::class);
    $role = fn (RoleName $r) => Role::findByName($r->value);

    expect($role(RoleName::SuperAdmin)->hasPermissionTo('roles.manage'))->toBeTrue()
        ->and($role(RoleName::SuperAdmin)->hasPermissionTo('attendance.mark'))->toBeFalse()
        ->and($role(RoleName::Admin)->hasPermissionTo('staff.manage'))->toBeTrue()
        ->and($role(RoleName::Admin)->hasPermissionTo('audit.view'))->toBeTrue()
        ->and($role(RoleName::Admin)->hasPermissionTo('roles.manage'))->toBeFalse()
        ->and($role(RoleName::Hod)->hasPermissionTo('staff.manage'))->toBeTrue()
        ->and($role(RoleName::Hod)->hasPermissionTo('marks.verify'))->toBeTrue()
        ->and($role(RoleName::Faculty)->hasPermissionTo('staff.manage'))->toBeFalse()
        ->and($role(RoleName::Faculty)->hasPermissionTo('attendance.mark'))->toBeTrue()
        ->and($role(RoleName::Accountant)->hasPermissionTo('fees.collect'))->toBeTrue()
        ->and($role(RoleName::Student)->hasPermissionTo('fees.pay'))->toBeTrue()
        ->and($role(RoleName::Parent)->hasPermissionTo('assignments.submit'))->toBeFalse();
});

it('restores a system role bundle but leaves custom roles alone', function () {
    $this->seed(RolePermissionSeeder::class);
    Role::findByName('faculty')->revokePermissionTo('attendance.mark');
    $custom = Role::create(['name' => 'exam-cell']);
    $custom->givePermissionTo('exams.manage');

    $this->seed(RolePermissionSeeder::class);

    expect(Role::findByName('faculty')->hasPermissionTo('attendance.mark'))->toBeTrue()
        ->and(Role::findByName('exam-cell')->permissions->pluck('name')->all())->toBe(['exams.manage']);
});
