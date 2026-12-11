<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\Department;
use Spatie\Permission\Models\Role;

beforeEach(fn () => seedRoles());

it('renders every Phase 1A page for a super admin', function () {
    $root = userWithRole(RoleName::SuperAdmin);
    $faculty = facultyIn(Department::factory()->create());

    $this->actingAs($root);

    foreach ([
        route('admin.dashboard'), route('staff.index'), route('staff.create'), route('staff.import'),
        route('staff.show', $faculty), route('staff.edit', $faculty),
        route('admin.roles.index'), route('admin.roles.create'), route('admin.roles.edit', Role::findByName('faculty')),
        route('admin.roles.edit', Role::findByName('super-admin')), route('admin.users.roles', $faculty),
        route('account.security'), route('account.password.edit'), route('account.two-factor.show'),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});

it('renders the guest pages', function () {
    foreach (['/login', '/forgot-password', '/reset-password/some-token'] as $url) {
        $this->get($url)->assertOk();
    }
});
