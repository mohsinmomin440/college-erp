<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Exceptions\Domain\LastSuperAdminException;
use App\Exceptions\Domain\StaffActionNotAllowedException;
use App\Livewire\Admin\Roles\RoleEdit;
use App\Livewire\Admin\Roles\RoleIndex;
use App\Livewire\Admin\Roles\UserRoles;
use App\Livewire\Staff\StaffIndex;
use App\Services\Accounts\AccountService;
use App\Services\Accounts\RoleService;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    seedRoles();
    $this->root = userWithRole(RoleName::SuperAdmin);
});

it('is only for users with roles.manage', function () {
    $this->actingAs($this->root)->get(route('admin.roles.index'))->assertOk()->assertSee('Super Admin');
    $this->actingAs(userWithRole(RoleName::Admin))->get(route('admin.roles.index'))->assertForbidden();
    $this->actingAs(facultyIn())->get(route('admin.roles.create'))->assertForbidden();
});

it('creates a custom role with grouped permissions and audits it', function () {
    Livewire::actingAs($this->root)->test(RoleEdit::class)
        ->set('form.name', 'Exam Cell')
        ->set('form.permissions', ['exams.manage', 'results.view'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $role = Role::findByName('exam-cell');
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['exams.manage', 'results.view']);
    $this->assertDatabaseHas('activity_log', ['event' => 'role_created', 'causer_id' => $this->root->id]);
});

it('validates role input', function () {
    Livewire::actingAs($this->root)->test(RoleEdit::class)
        ->set('form.name', 'admin')
        ->set('form.permissions', ['not.a.permission'])
        ->call('save')
        ->assertHasErrors(['form.name', 'form.permissions.0']);
});

it('edits a system role bundle but never renames it', function () {
    $faculty = Role::findByName('faculty');

    Livewire::actingAs($this->root)->test(RoleEdit::class, ['role' => $faculty])
        ->set('form.permissions', ['attendance.mark'])
        ->call('save')
        ->assertHasNoErrors();
    expect($faculty->fresh()->permissions->pluck('name')->all())->toBe(['attendance.mark']);

    Livewire::actingAs($this->root)->test(RoleEdit::class, ['role' => $faculty])
        ->set('form.name', 'teacher')
        ->call('save')
        ->assertDispatched('toast', type: 'error');
    expect(Role::query()->where('name', 'faculty')->exists())->toBeTrue();
});

it('locks the super-admin bundle', function () {
    $sa = Role::findByName('super-admin');
    $before = $sa->permissions()->count();

    Livewire::actingAs($this->root)->test(RoleEdit::class, ['role' => $sa])
        ->set('form.permissions', [])
        ->call('save');

    expect($sa->permissions()->count())->toBe($before);
});

it('never deletes system roles or roles in use', function () {
    Livewire::actingAs($this->root)->test(RoleIndex::class)
        ->call('delete', Role::findByName('super-admin')->id)
        ->assertForbidden();
    expect(Role::query()->where('name', 'super-admin')->exists())->toBeTrue();

    $custom = Role::create(['name' => 'exam-cell']);
    facultyIn()->assignRole('exam-cell');
    Livewire::actingAs($this->root)->test(RoleIndex::class)->call('delete', $custom->id)->assertDispatched('toast', type: 'error');
    expect(Role::query()->where('name', 'exam-cell')->exists())->toBeTrue();

    $unused = Role::create(['name' => 'library']);
    Livewire::actingAs($this->root)->test(RoleIndex::class)->call('delete', $unused->id)->assertDispatched('toast', type: 'success');
    expect(Role::query()->where('name', 'library')->exists())->toBeFalse();
});

describe('user roles', function () {
    it('assigns roles, shows effective permissions and blocks hand-assigned student/parent roles', function () {
        $f = facultyIn();

        $this->actingAs($this->root)->get(route('admin.users.roles', $f))->assertOk()->assertSee('attendance.mark');

        Livewire::actingAs($this->root)->test(UserRoles::class, ['user' => $f])
            ->set('roles', ['faculty', 'hod'])
            ->call('save')
            ->assertDispatched('toast', type: 'success');
        expect($f->fresh()->hasRole('hod'))->toBeTrue();

        Livewire::actingAs($this->root)->test(UserRoles::class, ['user' => $f])
            ->set('roles', ['faculty', 'student'])
            ->call('save')
            ->assertDispatched('toast', type: 'error');
        expect($f->fresh()->hasRole('student'))->toBeFalse();
    });

    it('needs a faculty profile for the faculty/HOD roles', function () {
        $accountant = userWithRole(RoleName::Accountant);

        expect(fn () => app(RoleService::class)->syncUserRoles($accountant, ['accountant', 'hod'], $this->root))
            ->toThrow(StaffActionNotAllowedException::class);
    });

    it('keeps the last super admin (role removal and deactivation are blocked)', function () {
        Livewire::actingAs($this->root)->test(UserRoles::class, ['user' => $this->root])
            ->set('roles', ['admin'])
            ->call('save')
            ->assertDispatched('toast', type: 'error');
        expect($this->root->fresh()->isSuperAdmin())->toBeTrue();

        $other = userWithRole(RoleName::Admin);
        expect(fn () => app(AccountService::class)->deactivate($this->root, $other))->toThrow(LastSuperAdminException::class);
        expect($this->root->fresh()->status)->toBe(UserStatus::Active);
    });

    it('allows removing super admin when another active one exists', function () {
        $second = userWithRole(RoleName::SuperAdmin);

        app(RoleService::class)->syncUserRoles($second, ['admin'], $this->root);

        expect($second->fresh()->isSuperAdmin())->toBeFalse();
        $this->assertDatabaseHas('activity_log', ['event' => 'roles_changed', 'subject_id' => $second->id]);
    });

    it('reflects a removed role on the very next request', function () {
        $admin = userWithRole(RoleName::Admin);
        $this->actingAs($admin)->get(route('staff.index'))->assertOk();

        app(RoleService::class)->syncUserRoles($admin, [], $this->root);

        $this->actingAs($admin->fresh())->get(route('staff.index'))->assertForbidden();
        Livewire::actingAs($admin->fresh())->test(StaffIndex::class)->assertForbidden();
    });
});
