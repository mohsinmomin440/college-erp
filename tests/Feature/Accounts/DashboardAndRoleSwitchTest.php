<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\Department;
use App\Models\User;
use App\Support\ActiveRole;
use App\Support\Navigation;
use Spatie\Permission\Models\Role;

beforeEach(fn () => seedRoles());

function sidebarLabels(User $user): array
{
    return collect(app(Navigation::class)->for($user))->flatMap(fn (array $g) => array_column($g['items'], 'label'))->all();
}

it('sends each role to its own dashboard', function (RoleName $role, string $route) {
    $user = $role === RoleName::Faculty ? facultyIn() : userWithRole($role);

    $this->actingAs($user)->get('/')->assertRedirect('/dashboard');
    $this->get(route('dashboard'))->assertRedirect(route($route));
    $this->get(route($route))->assertOk();
})->with([
    [RoleName::SuperAdmin, 'admin.dashboard'],
    [RoleName::Admin, 'admin.dashboard'],
    [RoleName::Faculty, 'faculty.dashboard'],
    [RoleName::Accountant, 'accountant.dashboard'],
    [RoleName::Student, 'student.dashboard'],
    [RoleName::Parent, 'parent.dashboard'],
]);

it('keeps dashboards role-only', function () {
    $faculty = facultyIn();

    $this->actingAs($faculty)->get(route('admin.dashboard'))->assertForbidden();
    $this->get(route('accountant.dashboard'))->assertForbidden();
    $this->get(route('hod.dashboard'))->assertForbidden();
});

it('shows a role switcher for multi-role users and drives the sidebar by the active role', function () {
    $hod = hodOf(Department::factory()->create());

    // Default = highest-priority role (HOD before Faculty).
    $this->actingAs($hod)->get(route('dashboard'))->assertRedirect(route('hod.dashboard'));
    $this->get(route('hod.dashboard'))->assertOk()->assertSee('role-switcher', false);
    expect(sidebarLabels($hod))->toContain('Staff');

    $this->post(route('account.role.switch'), ['role' => 'faculty'])->assertRedirect(route('faculty.dashboard'));
    expect(session(ActiveRole::SESSION_KEY))->toBe('faculty');

    app()->forgetScopedInstances();
    expect(sidebarLabels($hod->fresh()))->not->toContain('Staff');
});

it('refuses to switch to a role the user does not hold', function () {
    $this->actingAs(facultyIn())->post(route('account.role.switch'), ['role' => 'admin'])->assertForbidden();
    $this->post(route('account.role.switch'), [])->assertSessionHasErrors('role');
});

it('shows the Roles & Permissions menu only to super admins', function () {
    expect(sidebarLabels(userWithRole(RoleName::SuperAdmin)))->toContain('Roles & Permissions', 'Staff')
        ->and(sidebarLabels(userWithRole(RoleName::Admin)))->not->toContain('Roles & Permissions')->toContain('Staff')
        ->and(sidebarLabels(facultyIn()))->not->toContain('Staff', 'Roles & Permissions');
});

it('shows a generic dashboard to a user with only a custom role', function () {
    Role::create(['name' => 'visitor']);
    $user = User::factory()->create();
    $user->assignRole('visitor');

    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('no role with a dashboard');
});
