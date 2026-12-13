<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\RoleName;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AcademicSetupException;
use App\Livewire\Academic\DivisionBatches;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Period;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Academic\BatchAssignmentService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function makeDivisionWithBatchesAndStudents(): array
{
    seedRoles();
    $year = AcademicYear::factory()->current()->create();
    $deptCs = Department::factory()->create(['code' => 'CS', 'name' => 'Computer Science']);
    $deptCom = Department::factory()->create(['code' => 'COM', 'name' => 'Commerce']);

    $course = Course::factory()->create(['department_id' => $deptCs->id, 'code' => 'BCA']);
    $semester = Semester::factory()->create(['course_id' => $course->id, 'number' => 1]);
    $division = Division::factory()->create([
        'academic_year_id' => $year->id,
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'name' => 'A',
    ]);

    $batch1 = Batch::factory()->create(['division_id' => $division->id, 'name' => 'A1']);
    $batch2 = Batch::factory()->create(['division_id' => $division->id, 'name' => 'A2']);

    $s1 = Student::factory()->create([
        'academic_year_id' => $year->id,
        'course_id' => $course->id,
        'current_semester_id' => $semester->id,
        'division_id' => $division->id,
        'enrollment_no' => '2026BCA0001',
    ]);
    $s2 = Student::factory()->create([
        'academic_year_id' => $year->id,
        'course_id' => $course->id,
        'current_semester_id' => $semester->id,
        'division_id' => $division->id,
        'enrollment_no' => '2026BCA0002',
    ]);

    return compact('year', 'deptCs', 'deptCom', 'course', 'semester', 'division', 'batch1', 'batch2', 's1', 's2');
}

it('allows admin and same-department HOD to bulk assign and clear batches', function (): void {
    $ctx = makeDivisionWithBatchesAndStudents();
    $admin = userWithRole(RoleName::Admin);
    $hodCs = hodOf($ctx['deptCs']);

    $this->actingAs($admin)
        ->get(route('academic.divisions'))
        ->assertOk()
        ->assertSee('Assign batches');

    $this->actingAs($admin)
        ->get(route('academic.divisions.batches', $ctx['division']))
        ->assertOk()
        ->assertSee($ctx['s1']->enrollment_no)
        ->assertSee($ctx['batch1']->name);

    Livewire::actingAs($admin)
        ->test(DivisionBatches::class, ['division' => $ctx['division']])
        ->set('selected', [(string) $ctx['s1']->id, (string) $ctx['s2']->id])
        ->set('targetBatchId', (string) $ctx['batch1']->id)
        ->call('assignSelected')
        ->assertHasNoErrors();

    expect($ctx['s1']->fresh()->batches()->pluck('batches.id')->all())->toBe([$ctx['batch1']->id])
        ->and($ctx['s2']->fresh()->batches()->pluck('batches.id')->all())->toBe([$ctx['batch1']->id]);

    // Same-department HOD can open and move student s2 into batch A2 cleanly.
    $this->actingAs($hodCs)
        ->get(route('academic.divisions.batches', $ctx['division']))
        ->assertOk();

    Livewire::actingAs($hodCs)
        ->test(DivisionBatches::class, ['division' => $ctx['division']])
        ->set('selected', [(string) $ctx['s2']->id])
        ->set('targetBatchId', (string) $ctx['batch2']->id)
        ->call('assignSelected')
        ->assertHasNoErrors();

    expect($ctx['s2']->fresh()->batches()->pluck('batches.id')->all())->toBe([$ctx['batch2']->id]);

    // Clear batch removes student from division batches.
    Livewire::actingAs($admin)
        ->test(DivisionBatches::class, ['division' => $ctx['division']])
        ->set('selected', [(string) $ctx['s2']->id])
        ->call('clearSelected')
        ->assertHasNoErrors();

    expect($ctx['s2']->fresh()->batches()->count())->toBe(0);
});

it('forbids other-department HOD, faculty, and students from batch assignment', function (): void {
    $ctx = makeDivisionWithBatchesAndStudents();
    $hodOther = hodOf($ctx['deptCom']);
    $faculty = facultyIn($ctx['deptCs']);
    $studentUser = $ctx['s1']->user;

    $this->actingAs($hodOther)
        ->get(route('academic.divisions.batches', $ctx['division']))
        ->assertForbidden();

    Livewire::actingAs($hodOther)
        ->test(DivisionBatches::class, ['division' => $ctx['division']])
        ->assertForbidden();

    $this->actingAs($faculty)
        ->get(route('academic.divisions.batches', $ctx['division']))
        ->assertForbidden();

    $this->actingAs($studentUser)
        ->get(route('academic.divisions.batches', $ctx['division']))
        ->assertForbidden();
});

it('enforces at most one batch per division and rejects duplicate or invalid batch assignments', function (): void {
    $ctx = makeDivisionWithBatchesAndStudents();
    $admin = userWithRole(RoleName::Admin);
    $service = app(BatchAssignmentService::class);

    // Passing multiple batches for one student in a division is rejected.
    expect(fn () => $service->syncForStudent(
        $ctx['division'],
        $ctx['s1'],
        [$ctx['batch1']->id, $ctx['batch2']->id],
        $admin,
    ))->toThrow(AcademicSetupException::class, 'at most one batch per division');

    // Assigning batch belonging to another division is rejected.
    $otherDivision = Division::factory()->create([
        'academic_year_id' => $ctx['year']->id,
        'course_id' => $ctx['course']->id,
        'semester_id' => $ctx['semester']->id,
        'name' => 'B',
    ]);
    $otherBatch = Batch::factory()->create(['division_id' => $otherDivision->id, 'name' => 'B1']);

    expect(fn () => $service->assign($ctx['division'], $otherBatch, [$ctx['s1']->id], $admin))
        ->toThrow(AcademicSetupException::class, 'does not belong to this division');

    // Assigning a dropped student is rejected.
    $ctx['s2']->forceFill(['status' => StudentStatus::Dropped])->save();

    expect(fn () => $service->assign($ctx['division'], $ctx['batch1'], [$ctx['s2']->id], $admin))
        ->toThrow(AcademicSetupException::class, 'not currently enrolled');

    // Reassigning student from A1 to A2 keeps exactly one batch row in the division.
    $service->assign($ctx['division'], $ctx['batch1'], [$ctx['s1']->id], $admin);
    $service->assign($ctx['division'], $ctx['batch2'], [$ctx['s1']->id], $admin);

    $pivotCount = DB::table('student_batches')
        ->where('student_id', $ctx['s1']->id)
        ->whereIn('batch_id', [$ctx['batch1']->id, $ctx['batch2']->id])
        ->count();

    expect($pivotCount)->toBe(1)
        ->and($ctx['s1']->fresh()->batches()->pluck('batches.id')->all())->toBe([$ctx['batch2']->id]);
});

it('allows moving a student after batch-lecture attendance exists with a warning and preserves attendance', function (): void {
    $ctx = makeDivisionWithBatchesAndStudents();
    $admin = userWithRole(RoleName::Admin);
    $facultyUser = facultyIn($ctx['deptCs']);
    $faculty = $facultyUser->faculty;
    $service = app(BatchAssignmentService::class);

    $service->assign($ctx['division'], $ctx['batch1'], [$ctx['s1']->id], $admin);

    $subject = Subject::factory()->create(['course_id' => $ctx['course']->id, 'semester_id' => $ctx['semester']->id]);
    $allocation = SubjectAllocation::factory()->create([
        'academic_year_id' => $ctx['year']->id,
        'division_id' => $ctx['division']->id,
        'subject_id' => $subject->id,
        'batch_id' => $ctx['batch1']->id,
        'faculty_id' => $faculty->id,
    ]);
    $period = Period::factory()->create();

    $session = AttendanceSession::query()->create([
        'subject_allocation_id' => $allocation->id,
        'division_id' => $ctx['division']->id,
        'batch_id' => $ctx['batch1']->id,
        'date' => today()->toDateString(),
        'period_id' => $period->id,
        'marked_by' => $faculty->id,
        'status' => SessionStatus::Open,
        'submitted_at' => now(),
    ]);
    AttendanceRecord::query()->create([
        'session_id' => $session->id,
        'student_id' => $ctx['s1']->id,
        'status' => AttendanceStatus::Present,
    ]);

    Livewire::actingAs($admin)
        ->test(DivisionBatches::class, ['division' => $ctx['division']])
        ->set('selected', [(string) $ctx['s1']->id])
        ->set('targetBatchId', (string) $ctx['batch2']->id)
        ->call('assignSelected')
        ->assertHasNoErrors()
        ->assertSee('attendance recorded for previous batch lectures');

    expect($ctx['s1']->fresh()->batches()->pluck('batches.id')->all())->toBe([$ctx['batch2']->id])
        ->and(AttendanceRecord::query()->where('session_id', $session->id)->where('student_id', $ctx['s1']->id)->exists())->toBeTrue();
});
