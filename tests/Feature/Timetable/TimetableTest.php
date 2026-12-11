<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Exceptions\Domain\AcademicSetupException;
use App\Exceptions\Domain\EntityInUseException;
use App\Exceptions\Domain\SlotConflictException;
use App\Exceptions\Domain\TimetableException;
use App\Livewire\Timetable\TimetableBuilder;
use App\Livewire\Timetable\TimetableView;
use App\Models\Batch;
use App\Models\Department;
use App\Models\Division;
use App\Models\Period;
use App\Models\Room;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Services\Academic\MasterDataService;
use App\Services\Academic\SubjectAllocationService;
use App\Services\Timetable\TimetableService;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    $this->setup = admissionSetup();
    $this->period = Period::factory()->create(['name' => 'P1', 'start_time' => '09:00', 'end_time' => '10:00']);
    $this->room = Room::factory()->create(['name' => 'R-101']);
    $this->teacher = facultyIn($this->setup->department, ['name' => 'Asha Rao']);
    $this->allocate = function (?Division $division = null, ?int $facultyId = null, ?Batch $batch = null): SubjectAllocation {
        $division ??= $this->setup->division;

        return SubjectAllocation::factory()->create([
            'division_id' => $division->id,
            'batch_id' => $batch?->id,
            'faculty_id' => $facultyId ?? $this->teacher->faculty->id,
            'subject_id' => Subject::factory()->create(['course_id' => $division->course_id, 'semester_id' => $division->semester_id])->id,
        ]);
    };
    $this->place = fn (SubjectAllocation $allocation, array $extra = []): TimetableEntry => app(TimetableService::class)->save(null, [
        'division_id' => $allocation->division_id, 'day_of_week' => 1, 'period_id' => $this->period->id,
        'subject_allocation_id' => $allocation->id, ...$extra,
    ]);
});

it('places a lecture with year, semester, batch and faculty from the allocation', function (): void {
    $entry = ($this->place)(($this->allocate)(), ['room_id' => $this->room->id]);

    expect($entry->academic_year_id)->toBe($this->setup->year->id)
        ->and($entry->semester_id)->toBe($this->setup->semester->id)
        ->and($entry->faculty_id)->toBe($this->teacher->faculty->id)
        ->and($entry->effective_from->toDateString())->toBe($this->setup->year->start_date->toDateString());
});

it('rejects a faculty member in two places at once', function (): void {
    ($this->place)(($this->allocate)());
    $otherDivision = Division::factory()->create(['semester_id' => $this->setup->semester->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'B']);

    expect(fn () => ($this->place)(($this->allocate)($otherDivision)))->toThrow(SlotConflictException::class, 'Faculty busy');
});

it('rejects a room used twice in the same slot', function (): void {
    ($this->place)(($this->allocate)(), ['room_id' => $this->room->id]);
    $otherDivision = Division::factory()->create(['semester_id' => $this->setup->semester->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'B']);

    expect(fn () => ($this->place)(($this->allocate)($otherDivision, facultyIn($this->setup->department)->faculty->id), ['room_id' => $this->room->id]))
        ->toThrow(SlotConflictException::class, 'Room busy');
});

it('rejects two lectures for the same division and the same batch, but allows different batches', function (): void {
    $a1 = Batch::factory()->create(['division_id' => $this->setup->division->id, 'name' => 'A1']);
    $a2 = Batch::factory()->create(['division_id' => $this->setup->division->id, 'name' => 'A2']);
    $other = fn () => facultyIn($this->setup->department)->faculty->id;

    ($this->place)(($this->allocate)(null, null, $a1));
    expect(($this->place)(($this->allocate)(null, $other(), $a2))->batch_id)->toBe($a2->id); // different batches share a period

    expect(fn () => ($this->place)(($this->allocate)(null, $other(), $a1)))->toThrow(SlotConflictException::class, 'This batch')
        ->and(fn () => ($this->place)(($this->allocate)(null, $other())))->toThrow(SlotConflictException::class, 'The division');
});

it('rejects a batch lecture when the whole division is busy', function (): void {
    ($this->place)(($this->allocate)());
    $a1 = Batch::factory()->create(['division_id' => $this->setup->division->id, 'name' => 'A1']);

    expect(fn () => ($this->place)(($this->allocate)(null, facultyIn($this->setup->department)->faculty->id, $a1)))->toThrow(SlotConflictException::class);
});

it('allows the same slot when the effective dates do not overlap', function (): void {
    $start = $this->setup->year->start_date;
    ($this->place)(($this->allocate)(), ['effective_to' => $start->copy()->addMonths(2)->toDateString()]);

    $later = ($this->place)(($this->allocate)(), ['effective_from' => $start->copy()->addMonths(2)->addDay()->toDateString()]);
    expect($later->exists)->toBeTrue();

    expect(fn () => ($this->place)(($this->allocate)(), ['effective_from' => $start->copy()->addMonth()->toDateString()]))->toThrow(SlotConflictException::class);
});

it('refuses breaks, foreign allocations and dates outside the year', function (): void {
    $break = Period::factory()->create(['is_break' => true, 'start_time' => '11:00', 'end_time' => '11:30']);
    $allocation = ($this->allocate)();
    $otherDivision = Division::factory()->create(['semester_id' => $this->setup->semester->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'B']);

    expect(fn () => ($this->place)($allocation, ['period_id' => $break->id]))->toThrow(TimetableException::class, 'break')
        ->and(fn () => ($this->place)($allocation, ['division_id' => $otherDivision->id]))->toThrow(TimetableException::class, 'does not belong')
        ->and(fn () => ($this->place)($allocation, ['effective_from' => '2030-01-01']))->toThrow(TimetableException::class, 'inside')
        ->and(fn () => ($this->place)($allocation, ['day_of_week' => 7]))->toThrow(TimetableException::class);
});

it('moves lectures to a new faculty only when they are free', function (): void {
    $allocation = ($this->allocate)();
    $entry = ($this->place)($allocation);
    $busy = facultyIn($this->setup->department);
    $otherDivision = Division::factory()->create(['semester_id' => $this->setup->semester->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'B']);
    ($this->place)(($this->allocate)($otherDivision, $busy->faculty->id));
    $service = app(SubjectAllocationService::class);
    $data = fn (int $facultyId) => ['division_id' => $allocation->division_id, 'subject_id' => $allocation->subject_id, 'batch_id' => null, 'faculty_id' => $facultyId];

    expect(fn () => $service->save($allocation->fresh(), $data($busy->faculty->id)))->toThrow(SlotConflictException::class);
    expect($allocation->fresh()->faculty_id)->toBe($this->teacher->faculty->id);

    $free = facultyIn($this->setup->department);
    $service->save($allocation->fresh(), $data($free->faculty->id));
    expect($entry->fresh()->faculty_id)->toBe($free->faculty->id);

    $otherSubject = Subject::factory()->create(['course_id' => $this->setup->course->id, 'semester_id' => $this->setup->semester->id]);
    expect(fn () => $service->save($allocation->fresh(), [...$data($free->faculty->id), 'subject_id' => $otherSubject->id]))->toThrow(AcademicSetupException::class, 'only its faculty');
});

it('blocks deleting periods, rooms and allocations used in the timetable', function (): void {
    $allocation = ($this->allocate)();
    ($this->place)($allocation, ['room_id' => $this->room->id]);
    $service = app(MasterDataService::class);

    foreach ([$this->period, $this->room, $allocation] as $model) {
        expect(fn () => $service->delete($model->fresh()))->toThrow(EntityInUseException::class);
    }
});

// ── Builder page ───────────────────────────────────────────────────────────

it('builds the timetable from the grid', function (): void {
    $admin = userWithRole(RoleName::Admin);
    $allocation = ($this->allocate)();

    Livewire::actingAs($admin)->test(TimetableBuilder::class)
        ->set('division_id', (string) $this->setup->division->id)
        ->call('openCell', 1, $this->period->id)->assertDispatched('open-modal', name: TimetableBuilder::MODAL)
        ->set('subject_allocation_id', (string) $allocation->id)->set('room_id', (string) $this->room->id)
        ->call('save')->assertHasNoErrors()
        ->assertSee($allocation->subject->code)->assertSee('R-101');

    $entry = TimetableEntry::query()->sole();
    $otherDivision = Division::factory()->create(['semester_id' => $this->setup->semester->id, 'academic_year_id' => $this->setup->year->id, 'name' => 'B']);
    $clash = ($this->allocate)($otherDivision);

    Livewire::actingAs($admin)->test(TimetableBuilder::class)
        ->set('division_id', (string) $otherDivision->id)
        ->call('openCell', 1, $this->period->id)
        ->set('subject_allocation_id', (string) $clash->id)
        ->call('save')->assertHasErrors('form')->assertSee('Faculty busy');

    Livewire::actingAs($admin)->test(TimetableBuilder::class)
        ->set('division_id', (string) $this->setup->division->id)
        ->call('delete', $entry->id);
    expect(TimetableEntry::query()->count())->toBe(0);
});

it('limits HODs to their department and keeps faculty out of the builder', function (): void {
    $hod = hodOf($this->setup->department);
    $otherHod = hodOf(Department::factory()->create());
    $entry = ($this->place)(($this->allocate)());

    $this->actingAs($hod)->get(route('timetable.index', ['division' => $this->setup->division->id]))->assertOk()->assertSee($entry->allocation->subject->code);
    $this->flushSession();
    $this->actingAs($this->teacher)->get(route('timetable.index'))->assertForbidden();

    Livewire::actingAs($otherHod)->test(TimetableBuilder::class)
        ->set('division_id', (string) $this->setup->division->id)
        ->assertSet('division_id', '')
        ->call('edit', $entry->id)->assertStatus(404);
});

// ── Views ──────────────────────────────────────────────────────────────────

it('shows each person the timetables they may see', function (): void {
    $entry = ($this->place)(($this->allocate)(), ['room_id' => $this->room->id]);
    $stranger = facultyIn($this->setup->department);

    $this->actingAs($this->teacher)->get(route('timetable.me'))->assertRedirect(route('timetable.view', ['mode' => 'faculty', 'id' => $this->teacher->faculty->id]));
    Livewire::actingAs($this->teacher)->test(TimetableView::class, ['mode' => 'faculty', 'id' => $this->teacher->faculty->id])
        ->assertSee($entry->allocation->subject->code)->assertSeeText('Workload: 1 lectures · 1 hours per week');
    Livewire::actingAs($this->teacher)->test(TimetableView::class, ['mode' => 'division', 'id' => $this->setup->division->id])->assertOk();

    Livewire::actingAs($stranger)->test(TimetableView::class, ['mode' => 'faculty', 'id' => $this->teacher->faculty->id])->assertForbidden();
    Livewire::actingAs($stranger)->test(TimetableView::class, ['mode' => 'room', 'id' => $this->room->id])->assertForbidden();
    Livewire::actingAs(userWithRole(RoleName::Admin))->test(TimetableView::class, ['mode' => 'room', 'id' => $this->room->id])->assertSee('R-101')->assertSee($entry->allocation->subject->code);
});

it('shows a student their division and own batch only', function (): void {
    $a1 = Batch::factory()->create(['division_id' => $this->setup->division->id, 'name' => 'A1']);
    $a2 = Batch::factory()->create(['division_id' => $this->setup->division->id, 'name' => 'A2']);
    $p2 = Period::factory()->create(['name' => 'P2', 'start_time' => '10:00', 'end_time' => '11:00']);
    $theory = ($this->allocate)();
    ($this->place)($theory);
    $labA1 = ($this->allocate)(null, facultyIn($this->setup->department)->faculty->id, $a1);
    $labA2 = ($this->allocate)(null, facultyIn($this->setup->department)->faculty->id, $a2);
    ($this->place)($labA1, ['period_id' => $p2->id]);
    ($this->place)($labA2, ['period_id' => $p2->id]);

    $student = Student::factory()->create(['division_id' => $this->setup->division->id]);
    $student->batches()->attach($a1->id);
    $student->user->forceFill(['status' => UserStatus::Active])->save();

    $this->actingAs($student->user)->get(route('timetable.me'))->assertRedirect(route('timetable.view', ['mode' => 'student', 'id' => $student->id]));
    Livewire::actingAs($student->user)->test(TimetableView::class, ['mode' => 'student', 'id' => $student->id])
        ->assertSee($theory->subject->code)->assertSee($labA1->subject->code)->assertDontSee($labA2->subject->code);

    $other = Student::factory()->create(['division_id' => $this->setup->division->id]);
    Livewire::actingAs($student->user)->test(TimetableView::class, ['mode' => 'student', 'id' => $other->id])->assertForbidden();
});
