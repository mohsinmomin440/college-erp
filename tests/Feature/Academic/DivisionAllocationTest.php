<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\RoleName;
use App\Exceptions\Domain\AcademicSetupException;
use App\Livewire\Academic\BatchIndex;
use App\Livewire\Academic\DivisionIndex;
use App\Livewire\Academic\SubjectAllocationIndex;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Academic\SubjectAllocationService;
use Livewire\Livewire;

beforeEach(function () {
    seedRoles();
    $this->admin = userWithRole(RoleName::Admin);
    $this->cs = Department::factory()->create(['code' => 'CS']);
    $this->year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $this->course = Course::factory()->withSemesters()->create(['department_id' => $this->cs->id, 'code' => 'BCA']);
    $this->sem1 = $this->course->semesters()->where('number', 1)->firstOrFail();
    $this->division = Division::factory()->create(['semester_id' => $this->sem1->id, 'academic_year_id' => $this->year->id, 'name' => 'A']);
    $this->subject = Subject::factory()->create(['semester_id' => $this->sem1->id, 'code' => 'BCA-101', 'name' => 'Programming in C']);
    $this->teacher = facultyIn($this->cs, ['name' => 'Asha Teacher']);
});

describe('divisions and batches', function () {
    it('creates a division in the year being viewed', function () {
        Livewire::actingAs($this->admin)->test(DivisionIndex::class)
            ->assertSet('filters.academic_year_id', (string) $this->year->id)
            ->call('create')
            ->assertSet('form.academic_year_id', (string) $this->year->id)
            ->set('form.course_id', (string) $this->course->id)
            ->set('form.semester_id', (string) $this->sem1->id)
            ->set('form.name', 'b')
            ->call('save')
            ->assertHasNoErrors();

        expect(Division::query()->where('name', 'B')->sole()->course_id)->toBe($this->course->id);
    });

    it('keeps division names unique per semester and year', function () {
        Livewire::actingAs($this->admin)->test(DivisionIndex::class)
            ->call('create')
            ->set('form.course_id', (string) $this->course->id)
            ->set('form.semester_id', (string) $this->sem1->id)
            ->set('form.name', 'A')
            ->set('form.capacity', '0')
            ->call('save')
            ->assertHasErrors(['form.name' => 'unique', 'form.capacity']);
    });

    it('keeps batch names unique per division and lists batches by year', function () {
        Batch::factory()->create(['division_id' => $this->division->id, 'name' => 'A1']);
        $oldYear = AcademicYear::factory()->startingIn(2020)->create();
        Batch::factory()->create(['division_id' => Division::factory()->create(['academic_year_id' => $oldYear->id])->id, 'name' => 'OLD1']);

        Livewire::actingAs($this->admin)->test(BatchIndex::class)
            ->assertSee('A1')->assertDontSee('OLD1')
            ->call('create')
            ->set('form.division_id', (string) $this->division->id)
            ->set('form.name', 'a1')
            ->call('save')
            ->assertHasErrors(['form.name' => 'unique']);
    });

    it('cannot delete a division with allocations, but its batches go with an unused one', function () {
        SubjectAllocation::factory()->create(['division_id' => $this->division->id, 'subject_id' => $this->subject->id]);
        $unused = Division::factory()->create(['semester_id' => $this->sem1->id, 'academic_year_id' => $this->year->id, 'name' => 'Z']);
        Batch::factory()->create(['division_id' => $unused->id]);

        Livewire::actingAs($this->admin)->test(DivisionIndex::class)
            ->call('delete', $this->division->id)->assertDispatched('toast', type: 'error')
            ->call('delete', $unused->id)->assertDispatched('toast', type: 'success');

        expect(Division::query()->find($this->division->id))->not->toBeNull()
            ->and(Batch::query()->where('division_id', $unused->id)->count())->toBe(0);
    });
});

describe('subject allocation', function () {
    it('allocates a faculty to a subject and division, taking the year from the division', function () {
        Livewire::actingAs($this->admin)->test(SubjectAllocationIndex::class)
            ->call('create')
            ->set('form.division_id', (string) $this->division->id)
            ->set('form.subject_id', (string) $this->subject->id)
            ->set('form.faculty_id', (string) $this->teacher->faculty->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Programming in C')->assertSee('Asha Teacher');

        $allocation = SubjectAllocation::query()->sole();
        expect($allocation->academic_year_id)->toBe($this->year->id)
            ->and($allocation->batch_id)->toBeNull();
    });

    it('rejects a second faculty for the same subject + division (even with batch NULL)', function () {
        $service = app(SubjectAllocationService::class);
        $service->save(null, ['division_id' => $this->division->id, 'subject_id' => $this->subject->id, 'faculty_id' => $this->teacher->faculty->id]);

        expect(fn () => $service->save(null, ['division_id' => $this->division->id, 'subject_id' => $this->subject->id, 'faculty_id' => facultyIn($this->cs)->faculty->id]))
            ->toThrow(AcademicSetupException::class, 'already allocated');
        expect(SubjectAllocation::query()->count())->toBe(1);
    });

    it('allows one allocation per batch next to the whole-division one', function () {
        $a1 = Batch::factory()->create(['division_id' => $this->division->id, 'name' => 'A1']);
        $a2 = Batch::factory()->create(['division_id' => $this->division->id, 'name' => 'A2']);
        $service = app(SubjectAllocationService::class);
        $base = ['division_id' => $this->division->id, 'subject_id' => $this->subject->id, 'faculty_id' => $this->teacher->faculty->id];

        $service->save(null, $base);
        $service->save(null, [...$base, 'batch_id' => $a1->id]);
        $service->save(null, [...$base, 'batch_id' => $a2->id, 'faculty_id' => facultyIn($this->cs)->faculty->id]);

        expect(SubjectAllocation::query()->count())->toBe(3)
            ->and(fn () => $service->save(null, [...$base, 'batch_id' => $a1->id]))->toThrow(AcademicSetupException::class);
    });

    it('rejects inconsistent or inactive choices', function (Closure $data, string $message) {
        $data = $data->call($this);

        expect(fn () => app(SubjectAllocationService::class)->save(null, $data))->toThrow(AcademicSetupException::class, $message);
    })->with([
        'subject of another semester' => [function () {
            $sem2 = $this->course->semesters()->where('number', 2)->firstOrFail();

            return ['division_id' => $this->division->id, 'subject_id' => Subject::factory()->create(['semester_id' => $sem2->id])->id, 'faculty_id' => $this->teacher->faculty->id];
        }, 'does not belong'],
        'batch of another division' => [function () {
            return ['division_id' => $this->division->id, 'subject_id' => $this->subject->id, 'batch_id' => Batch::factory()->create()->id, 'faculty_id' => $this->teacher->faculty->id];
        }, 'batch does not belong'],
        'inactive subject' => [function () {
            $this->subject->update(['is_active' => false]);

            return ['division_id' => $this->division->id, 'subject_id' => $this->subject->id, 'faculty_id' => $this->teacher->faculty->id];
        }, 'subject is inactive'],
        'inactive faculty' => [function () {
            $this->teacher->faculty->update(['status' => EmploymentStatus::Inactive]);

            return ['division_id' => $this->division->id, 'subject_id' => $this->subject->id, 'faculty_id' => $this->teacher->faculty->id];
        }, 'not active'],
    ]);

    it('shows the validation errors of the form', function () {
        Livewire::actingAs($this->admin)->test(SubjectAllocationIndex::class)
            ->call('create')
            ->set('form.division_id', (string) $this->division->id)
            ->set('form.batch_id', (string) Batch::factory()->create()->id)
            ->call('save')
            ->assertHasErrors(['form.subject_id', 'form.faculty_id', 'form.batch_id']);
    });

    it('reassigns an allocation to another faculty', function () {
        $allocation = SubjectAllocation::factory()->create(['division_id' => $this->division->id, 'subject_id' => $this->subject->id, 'faculty_id' => $this->teacher->faculty->id]);
        $other = facultyIn($this->cs);

        Livewire::actingAs($this->admin)->test(SubjectAllocationIndex::class)
            ->call('edit', $allocation->id)
            ->assertSet('form.subject_id', (string) $this->subject->id)
            ->set('form.faculty_id', (string) $other->faculty->id)
            ->call('save')
            ->assertHasNoErrors();

        expect($allocation->fresh()->faculty_id)->toBe($other->faculty->id);
    });
});

describe('allocation scoping (roadmap 5.5)', function () {
    beforeEach(function () {
        $it = Department::factory()->create(['code' => 'IT']);
        $itCourse = Course::factory()->withSemesters()->create(['department_id' => $it->id]);
        $itDivision = Division::factory()->create(['semester_id' => $itCourse->semesters()->value('id'), 'academic_year_id' => $this->year->id]);

        $this->mine = SubjectAllocation::factory()->create(['division_id' => $this->division->id, 'subject_id' => $this->subject->id, 'faculty_id' => $this->teacher->faculty->id]);
        $this->colleague = SubjectAllocation::factory()->create(['division_id' => $this->division->id, 'faculty_id' => facultyIn($this->cs)->faculty->id]);
        $this->otherDept = SubjectAllocation::factory()->create(['division_id' => $itDivision->id, 'faculty_id' => facultyIn($it)->faculty->id]);
    });

    it('shows faculty only their own allocations', function () {
        expect(SubjectAllocation::query()->visibleTo($this->teacher)->pluck('id')->all())->toBe([$this->mine->id]);

        Livewire::actingAs($this->teacher)->test(SubjectAllocationIndex::class)
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('id')->all() === [$this->mine->id]);
    });

    it('shows an HOD their department', function () {
        $hod = hodOf($this->cs);

        expect(SubjectAllocation::query()->visibleTo($hod)->pluck('id')->sort()->values()->all())
            ->toBe([$this->mine->id, $this->colleague->id]);
    });

    it('shows nothing to an accountant and everything to an admin', function () {
        expect(SubjectAllocation::query()->visibleTo(userWithRole(RoleName::Accountant))->count())->toBe(0)
            ->and(SubjectAllocation::query()->visibleTo($this->admin)->count())->toBe(3);
    });

    it('returns 404 when faculty try to open someone else\'s allocation, 403 when they try to edit their own', function () {
        Livewire::actingAs($this->teacher)->test(SubjectAllocationIndex::class)
            ->call('edit', $this->colleague->id)->assertNotFound();

        Livewire::actingAs($this->teacher)->test(SubjectAllocationIndex::class)
            ->call('edit', $this->mine->id)->assertForbidden();

        Livewire::actingAs($this->teacher)->test(SubjectAllocationIndex::class)
            ->call('delete', $this->mine->id)->assertForbidden();

        expect(SubjectAllocation::query()->count())->toBe(3);
    });
});
