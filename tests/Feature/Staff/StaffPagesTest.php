<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Enums\StaffType;
use App\Enums\UserStatus;
use App\Livewire\Staff\StaffCreate;
use App\Livewire\Staff\StaffEdit;
use App\Livewire\Staff\StaffIndex;
use App\Livewire\Staff\StaffShow;
use App\Models\Department;
use App\Models\User;
use App\Notifications\StaffInviteNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    seedRoles();
    Notification::fake();
    $this->cs = Department::factory()->create(['code' => 'CS', 'name' => 'Computer Science']);
    $this->it = Department::factory()->create(['code' => 'IT', 'name' => 'Information Tech']);
    $this->admin = userWithRole(RoleName::Admin);
});

describe('list', function () {
    it('shows all staff to an admin', function () {
        $a = facultyIn($this->cs, ['name' => 'Asha CS']);
        $b = facultyIn($this->it, ['name' => 'Bhavin IT']);

        $this->actingAs($this->admin)->get(route('staff.index'))->assertOk()->assertSee('Add staff');

        Livewire::actingAs($this->admin)->test(StaffIndex::class)
            ->assertSee(['Asha CS', 'Bhavin IT'])
            ->set('filters.department', (string) $this->it->id)
            ->assertSee('Bhavin IT')->assertDontSee('Asha CS');
    });

    it('shows an HOD only their own department', function () {
        $hod = hodOf($this->cs);
        facultyIn($this->cs, ['name' => 'Asha CS']);
        facultyIn($this->it, ['name' => 'Bhavin IT']);

        Livewire::actingAs($hod)->test(StaffIndex::class)
            ->assertSee('Asha CS')
            ->assertDontSee('Bhavin IT')
            ->assertDontSee($this->admin->name);
    });

    it('is forbidden for faculty and accountants', function () {
        $this->actingAs(facultyIn($this->cs))->get(route('staff.index'))->assertForbidden();
        $this->actingAs(userWithRole(RoleName::Accountant))->get(route('staff.index'))->assertForbidden();
    });
});

describe('create', function () {
    it('lets an admin add a faculty member who gets an invite', function () {
        $this->actingAs($this->admin)->get(route('staff.create'))->assertOk();

        Livewire::actingAs($this->admin)->test(StaffCreate::class)
            ->set('form.name', 'Kiran Joshi')
            ->set('form.email', 'kiran@college.test')
            ->set('form.type', StaffType::Faculty->value)
            ->set('form.department_id', (string) $this->cs->id)
            ->set('form.designation', 'Lecturer')
            ->set('form.joining_date', '2025-06-01')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $user = User::query()->where('email', 'kiran@college.test')->firstOrFail();
        expect($user->status)->toBe(UserStatus::Invited)
            ->and($user->faculty->department_id)->toBe($this->cs->id);
        Notification::assertSentTo($user, StaffInviteNotification::class);
    });

    it('validates input', function () {
        User::factory()->create(['email' => 'taken@college.test', 'phone' => '9999999999']);

        Livewire::actingAs($this->admin)->test(StaffCreate::class)
            ->set('form.email', 'TAKEN@college.test')
            ->set('form.phone', '9999999999')
            ->set('form.type', StaffType::Faculty->value)
            ->call('save')
            ->assertHasErrors(['form.name', 'form.email', 'form.phone', 'form.department_id', 'form.designation']);

        Livewire::actingAs($this->admin)->test(StaffCreate::class)
            ->set('form.phone', 'abc')
            ->set('form.joining_date', now()->addYear()->toDateString())
            ->call('save')
            ->assertHasErrors(['form.phone', 'form.joining_date', 'form.type']);
    });

    it('does not let an admin create another admin', function () {
        Livewire::actingAs($this->admin)->test(StaffCreate::class)
            ->set('form.name', 'X')->set('form.email', 'x@college.test')
            ->set('form.type', StaffType::Admin->value)->set('form.designation', 'Office')
            ->call('save')
            ->assertHasErrors(['form.type']);

        expect(User::query()->where('email', 'x@college.test')->exists())->toBeFalse();
    });

    it('lets a super admin create an admin', function () {
        $root = userWithRole(RoleName::SuperAdmin);

        Livewire::actingAs($root)->test(StaffCreate::class)
            ->set('form.name', 'Office Head')->set('form.email', 'office@college.test')
            ->set('form.type', StaffType::Admin->value)->set('form.designation', 'Registrar')
            ->call('save')
            ->assertHasNoErrors();

        expect(User::query()->where('email', 'office@college.test')->firstOrFail()->hasRole('admin'))->toBeTrue();
    });

    it('limits an HOD to faculty in their own department', function () {
        $hod = hodOf($this->cs);

        // Pre-filled and locked to their department + faculty type.
        Livewire::actingAs($hod)->test(StaffCreate::class)
            ->assertSet('form.type', 'faculty')
            ->assertSet('form.department_id', (string) $this->cs->id)
            ->set('form.name', 'CS Lecturer')->set('form.email', 'cs.lect@college.test')->set('form.designation', 'Lecturer')
            ->call('save')
            ->assertHasNoErrors();

        // Tampered request: another department.
        Livewire::actingAs($hod)->test(StaffCreate::class)
            ->set('form.name', 'IT Lecturer')->set('form.email', 'it.lect@college.test')->set('form.designation', 'Lecturer')
            ->set('form.department_id', (string) $this->it->id)
            ->call('save')
            ->assertHasErrors(['form.department_id' => 'in']);

        // Tampered request: accountant.
        Livewire::actingAs($hod)->test(StaffCreate::class)
            ->set('form.name', 'Acc')->set('form.email', 'acc@college.test')->set('form.designation', 'Clerk')
            ->set('form.type', 'accountant')->set('form.department_id', '')
            ->call('save')
            ->assertHasErrors(['form.type']);

        expect(User::query()->whereIn('email', ['it.lect@college.test', 'acc@college.test'])->exists())->toBeFalse();
    });

    it('is forbidden for an HOD without a department link', function () {
        $hod = facultyIn($this->cs);
        $hod->assignRole('hod');

        $this->actingAs($hod)->get(route('staff.create'))->assertForbidden();
    });
});

describe('view, edit and IDOR', function () {
    it('lets faculty see their own profile but not a colleague’s (Faculty A vs B)', function () {
        $a = facultyIn($this->cs);
        $b = facultyIn($this->cs);

        $this->actingAs($a)->get(route('staff.show', $a))->assertOk()->assertSee($a->login_id);
        $this->actingAs($a)->get(route('staff.show', $b))->assertForbidden();
        $this->actingAs($a)->get(route('staff.edit', $b))->assertForbidden();

        Livewire::actingAs($a)->test(StaffShow::class, ['user' => $a])
            ->call('deactivate', $b->id)
            ->assertNotFound();
        expect($b->fresh()->status)->toBe(UserStatus::Active);
    });

    it('stops an HOD from viewing or editing another department', function () {
        $hod = hodOf($this->cs);
        $own = facultyIn($this->cs);
        $other = facultyIn($this->it);

        $this->actingAs($hod)->get(route('staff.show', $own))->assertOk();
        $this->actingAs($hod)->get(route('staff.edit', $own))->assertOk();
        $this->actingAs($hod)->get(route('staff.show', $other))->assertForbidden();
        $this->actingAs($hod)->get(route('staff.edit', $other))->assertForbidden();

        Livewire::actingAs($hod)->test(StaffIndex::class)->call('deactivate', $other->id)->assertNotFound();
        expect($other->fresh()->status)->toBe(UserStatus::Active);
    });

    it('lets an admin edit details and move department', function () {
        $f = facultyIn($this->cs);

        Livewire::actingAs($this->admin)->test(StaffEdit::class, ['user' => $f])
            ->assertSet('form.department_id', (string) $this->cs->id)
            ->set('form.name', 'Renamed Person')
            ->set('form.department_id', (string) $this->it->id)
            ->call('save')
            ->assertHasNoErrors();

        $f->refresh();
        expect($f->name)->toBe('Renamed Person')
            ->and($f->faculty->department_id)->toBe($this->it->id);
    });

    it('does not let an HOD move faculty to another department', function () {
        $hod = hodOf($this->cs);
        $f = facultyIn($this->cs);

        Livewire::actingAs($hod)->test(StaffEdit::class, ['user' => $f])
            ->set('form.department_id', (string) $this->it->id)
            ->set('form.designation', 'Senior Lecturer')
            ->call('save')
            ->assertHasNoErrors();

        $f->refresh();
        expect($f->faculty->department_id)->toBe($this->cs->id)
            ->and($f->faculty->designation)->toBe('Senior Lecturer');
    });

    it('protects super admins and admins from admins', function () {
        $root = userWithRole(RoleName::SuperAdmin);
        $otherAdmin = userWithRole(RoleName::Admin);

        $this->actingAs($this->admin)->get(route('staff.edit', $root))->assertForbidden();
        $this->actingAs($this->admin)->get(route('staff.edit', $otherAdmin))->assertForbidden();
        Livewire::actingAs($this->admin)->test(StaffIndex::class)->call('deactivate', $root->id)->assertForbidden();
    });
});

describe('account actions', function () {
    it('deactivates (blocking login) and reactivates', function () {
        $f = facultyIn($this->cs);

        Livewire::actingAs($this->admin)->test(StaffIndex::class)->call('deactivate', $f->id)->assertDispatched('toast');
        expect($f->fresh()->status)->toBe(UserStatus::Inactive)
            ->and($f->fresh()->faculty->status->value)->toBe('inactive');
        $this->assertDatabaseHas('activity_log', ['event' => 'deactivated', 'subject_id' => $f->id]);

        auth()->logout();
        $this->post(route('login.store'), ['login' => $f->login_id, 'password' => UserFactory::PASSWORD])
            ->assertSessionHasErrors(['login' => __('auth.failed')]);
        $this->assertGuest();

        Livewire::actingAs($this->admin)->test(StaffIndex::class)->call('reactivate', $f->id);
        expect($f->fresh()->status)->toBe(UserStatus::Invited); // never set a password via invite in this test
    });

    it('cannot deactivate yourself', function () {
        $root = userWithRole(RoleName::SuperAdmin);

        Livewire::actingAs($root)->test(StaffIndex::class)->call('deactivate', $root->id)->assertForbidden();
        expect($root->fresh()->status)->toBe(UserStatus::Active);
    });

    it('resends an invite only to invited users', function () {
        $invited = facultyIn($this->cs, ['status' => UserStatus::Invited]);
        $active = facultyIn($this->cs);

        Livewire::actingAs($this->admin)->test(StaffIndex::class)->call('resendInvite', $invited->id);
        Notification::assertSentTo($invited, StaffInviteNotification::class);

        Livewire::actingAs($this->admin)->test(StaffIndex::class)->call('resendInvite', $active->id)
            ->assertDispatched('toast', type: 'error');
        Notification::assertNotSentTo($active, StaffInviteNotification::class);
    });

    it('sends a password reset link instead of setting a password', function () {
        $f = facultyIn($this->cs);

        Livewire::actingAs($this->admin)->test(StaffShow::class, ['user' => $f])->call('sendPasswordReset', $f->id);

        Notification::assertSentTo($f, ResetPassword::class);
    });

    it('assigns an HOD and moves the role from the previous HOD', function () {
        $old = hodOf($this->cs);
        $new = facultyIn($this->cs);

        Livewire::actingAs($this->admin)->test(StaffShow::class, ['user' => $new])->call('assignHod', $new->id);

        expect($this->cs->fresh()->hod_faculty_id)->toBe($new->faculty->id)
            ->and($new->fresh()->hasRole('hod'))->toBeTrue()
            ->and($old->fresh()->hasRole('hod'))->toBeFalse();
    });

    it('does not let an HOD assign HODs', function () {
        $hod = hodOf($this->cs);
        $f = facultyIn($this->cs);

        Livewire::actingAs($hod)->test(StaffShow::class, ['user' => $f])->call('assignHod', $f->id)->assertForbidden();
    });
});
