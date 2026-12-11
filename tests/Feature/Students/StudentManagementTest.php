<?php

declare(strict_types=1);

use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\EntityInUseException;
use App\Livewire\Students\StudentCreate;
use App\Livewire\Students\StudentEdit;
use App\Livewire\Students\StudentIndex;
use App\Livewire\Students\StudentShow;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Services\Academic\MasterDataService;
use App\Services\Students\StudentProvisioningService;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    Notification::fake();
    $this->setup = admissionSetup();
    $this->admin = userWithRole(RoleName::Admin);
    $this->provision = fn (array $overrides = [], ?Division $division = null): Student => app(StudentProvisioningService::class)->provision(
        StudentData::fromArray(['name' => 'Aarav Mehta', 'dob' => '2007-01-01', 'gender' => 'male', 'category' => 'general',
            'address_line' => '1, Main Road', 'city' => 'Surat', 'state' => 'Gujarat', 'pincode' => '395001', ...$overrides]),
        GuardianData::fromArray(['guardian_name' => 'Rakesh Mehta', 'guardian_relation' => 'father', 'guardian_phone' => $overrides['guardian_phone'] ?? '9811100000']),
        $division ?? $this->setup->division,
    );
});

function studentFormValues(object $setup): array
{
    return [
        'form.division_id' => (string) $setup->division->id, 'form.name' => 'Neha Joshi', 'form.email' => 'neha@example.com',
        'form.dob' => '2006-09-30', 'form.gender' => 'female', 'form.category' => 'sc',
        'form.address_line' => '3, Park Street', 'form.city' => 'Vadodara', 'form.state' => 'Gujarat', 'form.pincode' => '390001',
        'form.guardian_name' => 'Suresh Joshi', 'form.guardian_relation' => 'father', 'form.guardian_phone' => '9822200000',
    ];
}

it('lets an admin add a student directly', function (): void {
    $component = Livewire::actingAs($this->admin)->test(StudentCreate::class);
    foreach (studentFormValues($this->setup) as $key => $value) {
        $component->set($key, $value);
    }
    $component->call('save')->assertHasNoErrors();

    $student = Student::query()->with('user')->sole();
    expect($student->enrollment_no)->toBe('2026BCA0001')
        ->and($student->admission_id)->toBeNull()
        ->and($student->user->email)->toBe('neha@example.com')
        ->and($student->guardians()->count())->toBe(1);
    $component->assertRedirect(route('students.show', $student));
});

it('validates the add-student form', function (): void {
    $component = Livewire::actingAs($this->admin)->test(StudentCreate::class);
    foreach ([...studentFormValues($this->setup), 'form.dob' => now()->subYears(5)->toDateString(), 'form.guardian_phone' => 'abc', 'form.division_id' => ''] as $key => $value) {
        $component->set($key, $value);
    }
    $component->call('save')->assertHasErrors(['form.dob', 'form.guardian_phone', 'form.division_id']);
    expect(Student::query()->count())->toBe(0);
});

it('numbers students per course and admission year', function (): void {
    $bcom = Course::factory()->withSemesters()->create(['department_id' => $this->setup->department->id, 'code' => 'B.COM']);
    $bcomDiv = Division::factory()->create(['semester_id' => $bcom->semesters()->where('number', 1)->value('id'), 'academic_year_id' => $this->setup->year->id]);

    expect(($this->provision)()->enrollment_no)->toBe('2026BCA0001')
        ->and(($this->provision)(['guardian_phone' => '9811100001'])->enrollment_no)->toBe('2026BCA0002')
        ->and(($this->provision)(['guardian_phone' => '9811100002'], $bcomDiv)->enrollment_no)->toBe('2026BCOM0001');
});

it('scopes the list to what each role may see', function (): void {
    $mine = ($this->provision)(['name' => 'Taught Student']);
    $otherDivision = Division::factory()->create(['semester_id' => $this->setup->semester->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'B']);
    $other = ($this->provision)(['name' => 'Other Student', 'guardian_phone' => '9811100009'], $otherDivision);

    $faculty = facultyIn($this->setup->department);
    SubjectAllocation::factory()->create(['division_id' => $this->setup->division->id, 'faculty_id' => $faculty->faculty->id]);

    Livewire::actingAs($faculty)->test(StudentIndex::class)->assertSee('Taught Student')->assertDontSee('Other Student');
    Livewire::actingAs($this->admin)->test(StudentIndex::class)->assertSee('Taught Student')->assertSee('Other Student');
    Livewire::actingAs(hodOf($this->setup->department))->test(StudentIndex::class)->assertSee('Other Student');
    Livewire::actingAs(hodOf(Department::factory()->create()))->test(StudentIndex::class)->assertDontSee('Taught Student');

    $parent = $mine->guardians()->sole()->user;
    $parent->forceFill(['status' => UserStatus::Active])->save();
    $mine->user->forceFill(['status' => UserStatus::Active])->save();
    Livewire::actingAs($parent)->test(StudentIndex::class)->assertSee('Taught Student')->assertDontSee('Other Student');

    $this->actingAs($faculty)->get(route('students.show', $mine))->assertOk();
    $this->actingAs($faculty)->get(route('students.show', $other))->assertForbidden();
    $this->flushSession();
    $this->actingAs($parent)->get(route('students.show', $other))->assertForbidden();
    $this->flushSession();
    $this->actingAs($mine->user)->get(route('students.show', $other))->assertForbidden();
});

it('sends a student to their own profile', function (): void {
    $student = ($this->provision)();
    $student->user->forceFill(['status' => UserStatus::Active])->save();

    $this->actingAs($student->user)->get(route('students.me'))->assertRedirect(route('students.show', $student));
    $this->actingAs($student->user)->get(route('students.show', $student))->assertOk()->assertSee($student->enrollment_no);
});

it('refuses the own-profile shortcut to non-students', function (): void {
    $this->actingAs($this->admin)->get(route('students.me'))->assertForbidden();
});

it('keeps writes to admins', function (): void {
    $student = ($this->provision)();

    foreach ([RoleName::Hod, RoleName::Faculty, RoleName::Accountant] as $role) {
        $user = userWithRole($role);
        $this->actingAs($user)->get(route('students.create'))->assertForbidden();
        $this->actingAs($user)->get(route('students.edit', $student))->assertForbidden();
    }

    $accountant = userWithRole(RoleName::Accountant);
    Livewire::actingAs($accountant)->test(StudentShow::class, ['student' => $student])->call('changeStatus', 'dropped')->assertForbidden();
    expect($student->fresh()->status)->toBe(StudentStatus::Active);
});

it('edits personal details and keeps emails unique', function (): void {
    $student = ($this->provision)(['email' => 'old@example.com']);
    User::factory()->create(['email' => 'taken@example.com']);

    Livewire::actingAs($this->admin)->test(StudentEdit::class, ['student' => $student])
        ->set('form.email', 'taken@example.com')->call('save')->assertHasErrors(['form.email'])
        ->set('form.email', 'new@example.com')->set('form.city', 'Rajkot')->call('save')->assertHasNoErrors()
        ->assertRedirect(route('students.show', $student));

    expect($student->fresh()->city)->toBe('Rajkot')
        ->and($student->user->fresh()->email)->toBe('new@example.com');
});

it('moves a student to another division of the same semester within capacity', function (): void {
    $student = ($this->provision)();
    $b = Division::factory()->create(['semester_id' => $this->setup->semester->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'B', 'capacity' => 1]);
    $sem2 = $this->setup->course->semesters()->where('number', 2)->value('id');
    $wrong = Division::factory()->create(['semester_id' => $sem2, 'academic_year_id' => $this->setup->year->id]);

    Livewire::actingAs($this->admin)->test(StudentShow::class, ['student' => $student])
        ->set('division_id', (string) $wrong->id)->call('moveDivision')->assertDispatched('toast', type: 'error')
        ->set('division_id', (string) $b->id)->call('moveDivision')->assertDispatched('toast', type: 'success');

    expect($student->fresh()->division_id)->toBe($b->id)
        ->and(StudentEnrollment::query()->where('student_id', $student->id)->value('division_id'))->toBe($b->id);

    $second = ($this->provision)(['guardian_phone' => '9811100005']);
    Livewire::actingAs($this->admin)->test(StudentShow::class, ['student' => $second])
        ->set('division_id', (string) $b->id)->call('moveDivision')->assertDispatched('toast', type: 'error');
    expect($second->fresh()->division_id)->toBe($this->setup->division->id);
});

it('drops and re-admits a student, deactivating the login', function (): void {
    $student = ($this->provision)();

    Livewire::actingAs($this->admin)->test(StudentShow::class, ['student' => $student])->call('changeStatus', 'dropped');
    expect($student->fresh()->status)->toBe(StudentStatus::Dropped)
        ->and($student->user->fresh()->status)->toBe(UserStatus::Inactive)
        ->and($student->enrollments()->value('status'))->toBe(EnrollmentStatus::Left);

    Livewire::actingAs($this->admin)->test(StudentShow::class, ['student' => $student])->call('changeStatus', 'active');
    expect($student->fresh()->status)->toBe(StudentStatus::Active)
        ->and($student->user->fresh()->status)->toBe(UserStatus::Invited)
        ->and($student->enrollments()->value('status'))->toBe(EnrollmentStatus::Active);

    Livewire::actingAs($this->admin)->test(StudentShow::class, ['student' => $student])->call('changeStatus', 'passed_out')->assertDispatched('toast', type: 'error');
});

it('blocks deleting a division, course or year that has students', function (): void {
    ($this->provision)();

    expect($this->setup->division->fresh()->deletionBlocker() ?? $this->setup->division->fresh()->dependents())->not->toBeEmpty();
    expect(fn () => app(MasterDataService::class)->delete($this->setup->division->fresh()))->toThrow(EntityInUseException::class);
});

it('shows the right sidebar items per role', function (): void {
    $student = ($this->provision)();
    $student->user->forceFill(['status' => UserStatus::Active])->save();
    $parent = $student->guardians()->sole()->user;
    $parent->forceFill(['status' => UserStatus::Active])->save();

    $this->actingAs($this->admin)->get(route('students.index'))->assertSee('Admissions')->assertSee(route('students.index'));
    $this->actingAs($student->user)->get(route('students.me'))->assertRedirect();
    $this->actingAs($parent)->get(route('students.index'))->assertOk()->assertSee('My Children');
    expect(Guardian::query()->count())->toBe(1);
});
