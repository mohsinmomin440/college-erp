<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Exceptions\Domain\EntityInUseException;
use App\Livewire\Academic\CourseIndex;
use App\Livewire\Academic\DepartmentIndex;
use App\Livewire\Academic\SemesterIndex;
use App\Livewire\Academic\SubjectIndex;
use App\Livewire\Staff\StaffCreate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Academic\MasterDataService;
use Livewire\Livewire;

beforeEach(function () {
    seedRoles();
    $this->admin = userWithRole(RoleName::Admin);
});

describe('departments', function () {
    it('creates a department with an upper-case unique code', function () {
        Livewire::actingAs($this->admin)->test(DepartmentIndex::class)
            ->call('create')
            ->set('form.name', 'Computer Science')
            ->set('form.code', 'cs')
            ->call('save')
            ->assertHasNoErrors();

        expect(Department::query()->sole()->code)->toBe('CS');

        Livewire::actingAs($this->admin)->test(DepartmentIndex::class)
            ->call('create')
            ->set('form.name', 'Another')
            ->set('form.code', 'CS')
            ->call('save')
            ->assertHasErrors(['form.code' => 'unique']);
    });

    it('blocks deleting a department with courses (Module 3 edge case)', function () {
        $department = Department::factory()->create(['name' => 'Commerce', 'code' => 'COM']);
        Course::factory()->count(2)->create(['department_id' => $department->id]);

        Livewire::actingAs($this->admin)->test(DepartmentIndex::class)
            ->call('delete', $department->id)
            ->assertDispatched('toast', type: 'error', message: 'Department Commerce (COM) is in use by 2 records (2 courses). Deactivate it instead.');

        expect(Department::query()->find($department->id))->not->toBeNull();
    });

    it('blocks deleting a department whose faculty were removed (soft-deleted rows still count)', function () {
        $department = Department::factory()->create();
        facultyIn($department)->faculty->delete();

        expect(fn () => app(MasterDataService::class)->delete($department))
            ->toThrow(EntityInUseException::class, '1 faculty member');
    });

    it('deletes an unused department', function () {
        $department = Department::factory()->create();

        Livewire::actingAs($this->admin)->test(DepartmentIndex::class)
            ->call('delete', $department->id)
            ->assertDispatched('toast', type: 'success');

        expect(Department::query()->find($department->id))->toBeNull();
        $this->assertDatabaseHas('activity_log', ['subject_type' => Department::class, 'subject_id' => $department->id, 'event' => 'deleted']);
    });

    it('deactivates instead: an inactive department takes no new staff', function () {
        $department = Department::factory()->create();

        Livewire::actingAs($this->admin)->test(DepartmentIndex::class)
            ->call('toggleActive', $department->id)
            ->assertDispatched('toast', type: 'success');

        expect($department->fresh()->is_active)->toBeFalse();

        Livewire::actingAs($this->admin)->test(StaffCreate::class)
            ->set('form.name', 'New Faculty')
            ->set('form.email', 'new@college.test')
            ->set('form.type', 'faculty')
            ->set('form.department_id', (string) $department->id)
            ->set('form.designation', 'Lecturer')
            ->call('save')
            ->assertHasErrors(['form.department_id']);
    });
});

describe('courses and semesters', function () {
    it('creates the semesters of a new course', function () {
        $department = Department::factory()->create();

        Livewire::actingAs($this->admin)->test(CourseIndex::class)
            ->call('create')
            ->set('form.department_id', (string) $department->id)
            ->set('form.name', 'Bachelor of Computer Applications')
            ->set('form.code', 'bca')
            ->set('form.duration_years', '3')
            ->set('form.total_semesters', '6')
            ->call('save')
            ->assertHasNoErrors();

        $course = Course::query()->sole();
        expect($course->code)->toBe('BCA')
            ->and($course->semesters()->pluck('name', 'number')->all())->toBe([1 => 'Semester 1', 2 => 'Semester 2', 3 => 'Semester 3', 4 => 'Semester 4', 5 => 'Semester 5', 6 => 'Semester 6']);
    });

    it('validates course input', function () {
        $inactive = Department::factory()->create(['is_active' => false]);

        Livewire::actingAs($this->admin)->test(CourseIndex::class)
            ->call('create')
            ->set('form.department_id', (string) $inactive->id)
            ->set('form.code', 'BAD CODE')
            ->set('form.duration_years', '9')
            ->set('form.total_semesters', '0')
            ->call('save')
            ->assertHasErrors(['form.department_id', 'form.name', 'form.code', 'form.duration_years', 'form.total_semesters']);
    });

    it('adds and removes semesters when the total changes', function () {
        $course = Course::factory()->withSemesters()->create(['total_semesters' => 4]);

        Livewire::actingAs($this->admin)->test(CourseIndex::class)
            ->call('edit', $course->id)->set('form.total_semesters', '6')->call('save')->assertHasNoErrors();
        expect($course->semesters()->count())->toBe(6);

        Livewire::actingAs($this->admin)->test(CourseIndex::class)
            ->call('edit', $course->id)->set('form.total_semesters', '2')->call('save')->assertHasNoErrors();
        expect($course->semesters()->pluck('number')->all())->toBe([1, 2]);
    });

    it('refuses to drop a semester that is in use', function () {
        $course = Course::factory()->withSemesters()->create(['total_semesters' => 4, 'code' => 'BCOM']);
        Subject::factory()->create(['semester_id' => $course->semesters()->where('number', 4)->value('id')]);

        Livewire::actingAs($this->admin)->test(CourseIndex::class)
            ->call('edit', $course->id)->set('form.total_semesters', '2')->call('save')
            ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error' && str_contains($p['message'], 'Semester 4 is in use by 1 record'));

        expect($course->fresh()->total_semesters)->toBe(4)
            ->and($course->semesters()->count())->toBe(4);
    });

    it('deletes an unused course together with its semesters, but not a course with subjects', function () {
        $unused = Course::factory()->withSemesters()->create();
        $used = Course::factory()->withSemesters()->create();
        Subject::factory()->create(['semester_id' => $used->semesters()->value('id')]);

        Livewire::actingAs($this->admin)->test(CourseIndex::class)
            ->call('delete', $unused->id)->assertDispatched('toast', type: 'success')
            ->call('delete', $used->id)->assertDispatched('toast', type: 'error');

        expect(Course::query()->find($unused->id))->toBeNull()
            ->and(Semester::query()->where('course_id', $unused->id)->count())->toBe(0)
            ->and(Course::query()->find($used->id))->not->toBeNull();
    });

    it('keeps semester numbers unique and within the course', function () {
        $course = Course::factory()->withSemesters()->create(['total_semesters' => 2]);

        Livewire::actingAs($this->admin)->test(SemesterIndex::class)
            ->call('create')->set('form.course_id', (string) $course->id)->set('form.number', '2')->set('form.name', 'Again')
            ->call('save')->assertHasErrors(['form.number' => 'unique']);

        Livewire::actingAs($this->admin)->test(SemesterIndex::class)
            ->call('create')->set('form.course_id', (string) $course->id)->set('form.number', '3')->set('form.name', 'Too far')
            ->call('save')->assertHasErrors(['form.number' => 'between']);
    });
});

describe('subjects', function () {
    it('creates a subject in a semester of its course', function () {
        $course = Course::factory()->withSemesters()->create();
        $semester = $course->semesters()->where('number', 3)->firstOrFail();

        Livewire::actingAs($this->admin)->test(SubjectIndex::class)
            ->call('create')
            ->set('form.course_id', (string) $course->id)
            ->set('form.semester_id', (string) $semester->id)
            ->set('form.code', 'cs-301')
            ->set('form.name', 'Data Structures')
            ->set('form.type', 'theory')
            ->set('form.credits', '4')
            ->set('form.internal_max', '30')->set('form.external_max', '70')
            ->set('form.internal_pass', '12')->set('form.external_pass', '28')->set('form.total_pass', '40')
            ->call('save')
            ->assertHasNoErrors();

        $subject = Subject::query()->sole();
        expect($subject->code)->toBe('CS-301')
            ->and($subject->semester_id)->toBe($semester->id)
            ->and($subject->maxMarks())->toBe(100);
    });

    it('rejects a semester of another course, a duplicate code and impossible pass marks', function () {
        $course = Course::factory()->withSemesters()->create();
        $other = Course::factory()->withSemesters()->create();
        Subject::factory()->create(['code' => 'CS-301']);

        Livewire::actingAs($this->admin)->test(SubjectIndex::class)
            ->call('create')
            ->set('form.course_id', (string) $course->id)
            ->set('form.semester_id', (string) $other->semesters()->value('id'))
            ->set('form.code', 'cs-301')
            ->set('form.name', 'Data Structures')
            ->set('form.type', 'lecture')
            ->set('form.credits', '4')
            ->set('form.internal_max', '30')->set('form.external_max', '70')
            ->set('form.internal_pass', '31')->set('form.external_pass', '71')->set('form.total_pass', '101')
            ->call('save')
            ->assertHasErrors(['form.semester_id', 'form.code', 'form.type', 'form.internal_pass', 'form.external_pass', 'form.total_pass']);
    });

    it('clears the semester when the course changes', function () {
        $course = Course::factory()->withSemesters()->create();

        Livewire::actingAs($this->admin)->test(SubjectIndex::class)
            ->call('create')
            ->set('form.course_id', (string) $course->id)
            ->set('form.semester_id', (string) $course->semesters()->value('id'))
            ->set('form.course_id', (string) Course::factory()->create()->id)
            ->assertSet('form.semester_id', '');
    });

    it('cannot delete an allocated subject', function () {
        $allocation = SubjectAllocation::factory()->create();

        Livewire::actingAs($this->admin)->test(SubjectIndex::class)
            ->call('delete', $allocation->subject_id)
            ->assertDispatched('toast', type: 'error');

        expect(Subject::query()->find($allocation->subject_id))->not->toBeNull();
    });
});
