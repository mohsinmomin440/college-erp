<?php

declare(strict_types=1);

use App\Actions\Academic\CloneYearAction;
use App\Enums\EmploymentStatus;
use App\Enums\RoleName;
use App\Exceptions\Domain\AcademicSetupException;
use App\Livewire\Academic\CloneYear;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use Livewire\Livewire;

beforeEach(function () {
    seedRoles();
    $this->admin = userWithRole(RoleName::Admin);
    $this->from = AcademicYear::factory()->startingIn(2025)->create();
    $this->to = AcademicYear::factory()->startingIn(2026)->current()->create();

    $cs = Department::factory()->create();
    $course = Course::factory()->withSemesters()->create(['department_id' => $cs->id]);
    $sem = $course->semesters()->value('id');

    $this->division = Division::factory()->create(['semester_id' => $sem, 'academic_year_id' => $this->from->id, 'name' => 'A', 'capacity' => 45]);
    $batch = Batch::factory()->create(['division_id' => $this->division->id, 'name' => 'A1']);
    Division::factory()->create(['semester_id' => $sem, 'academic_year_id' => $this->from->id, 'name' => 'OLD', 'is_active' => false]);

    $theory = Subject::factory()->create(['semester_id' => $sem]);
    $lab = Subject::factory()->create(['semester_id' => $sem]);
    $retired = Subject::factory()->create(['semester_id' => $sem, 'is_active' => false]);
    $this->teacher = facultyIn($cs);
    $leaver = facultyIn($cs);
    $leaver->faculty->update(['status' => EmploymentStatus::Inactive]);

    $make = fn (Subject $s, $faculty, ?Batch $b = null) => SubjectAllocation::factory()->create([
        'division_id' => $this->division->id, 'subject_id' => $s->id, 'batch_id' => $b?->id, 'faculty_id' => $faculty->faculty->id,
    ]);
    $make($theory, $this->teacher);
    $make($lab, $this->teacher, $batch);
    $make($retired, $this->teacher);              // skipped: inactive subject
    $make(Subject::factory()->create(['semester_id' => $sem]), $leaver); // skipped: inactive faculty
});

it('copies active divisions, batches and usable allocations into the target year', function () {
    $result = app(CloneYearAction::class)->execute($this->from, $this->to, $this->admin);

    expect($result->divisionsCreated)->toBe(1)
        ->and($result->batchesCreated)->toBe(1)
        ->and($result->allocationsCreated)->toBe(2)
        ->and($result->allocationsSkipped)->toBe(2);

    $copy = Division::query()->where('academic_year_id', $this->to->id)->sole();
    expect($copy->only(['name', 'capacity', 'semester_id']))->toBe(['name' => 'A', 'capacity' => 45, 'semester_id' => $this->division->semester_id])
        ->and($copy->batches()->pluck('name')->all())->toBe(['A1'])
        ->and(SubjectAllocation::query()->where('academic_year_id', $this->to->id)->where('division_id', $copy->id)->count())->toBe(2)
        ->and(SubjectAllocation::query()->where('academic_year_id', $this->to->id)->whereNotNull('batch_id')->value('batch_id'))
        ->toBe($copy->batches()->value('id'));

    $this->assertDatabaseHas('activity_log', ['event' => 'clone_year', 'subject_id' => $this->to->id]);
});

it('changes nothing on a dry run', function () {
    $before = [Division::query()->count(), Batch::query()->count(), SubjectAllocation::query()->count()];

    $result = app(CloneYearAction::class)->execute($this->from, $this->to, $this->admin, dryRun: true);

    expect($result->dryRun)->toBeTrue()
        ->and($result->allocationsCreated)->toBe(2)
        ->and([Division::query()->count(), Batch::query()->count(), SubjectAllocation::query()->count()])->toBe($before);
});

it('is idempotent and keeps allocations that already exist in the target year', function () {
    $action = app(CloneYearAction::class);
    $action->execute($this->from, $this->to, $this->admin);

    $existing = SubjectAllocation::query()->where('academic_year_id', $this->to->id)->whereNull('batch_id')->sole();
    $other = facultyIn(Department::factory()->create());
    $existing->update(['faculty_id' => $other->faculty->id]);

    $second = $action->execute($this->from, $this->to, $this->admin);

    expect($second->changesAnything())->toBeFalse()
        ->and($second->divisionsExisting)->toBe(1)
        ->and($second->allocationsExisting)->toBe(2)
        ->and($existing->fresh()->faculty_id)->toBe($other->faculty->id)
        ->and(SubjectAllocation::query()->where('academic_year_id', $this->to->id)->count())->toBe(2);
});

it('refuses the same year and an inactive target', function () {
    $action = app(CloneYearAction::class);

    expect(fn () => $action->execute($this->from, $this->from, $this->admin))->toThrow(AcademicSetupException::class);

    $this->to->update(['is_active' => false]);
    expect(fn () => $action->execute($this->from, $this->to, $this->admin))->toThrow(AcademicSetupException::class, 'inactive');
});

it('previews, then clones from the page', function () {
    $this->actingAs($this->admin)->get(route('academic.clone-year'))->assertOk()->assertSee('Copy one year');

    Livewire::actingAs($this->admin)->test(CloneYear::class)
        ->assertSet('to_year_id', (string) $this->to->id)
        ->assertSet('from_year_id', (string) $this->from->id)
        ->call('preview')
        ->assertSee('Preview — nothing has been changed yet')
        ->assertSet('result.allocationsCreated', 2)
        ->call('cloneYear')
        ->assertDispatched('toast', type: 'success', message: 'Copied 1 divisions, 1 batches and 2 allocations.')
        ->assertSet('result.dryRun', false);

    expect(Division::query()->where('academic_year_id', $this->to->id)->count())->toBe(1);
});

it('validates the page input', function () {
    Livewire::actingAs($this->admin)->test(CloneYear::class)
        ->set('from_year_id', (string) $this->to->id)
        ->set('to_year_id', (string) $this->to->id)
        ->call('preview')
        ->assertHasErrors(['to_year_id' => 'different']);
});

it('is for academic managers only', function () {
    $this->actingAs(hodOf(Department::factory()->create()))->get(route('academic.clone-year'))->assertForbidden();
});
