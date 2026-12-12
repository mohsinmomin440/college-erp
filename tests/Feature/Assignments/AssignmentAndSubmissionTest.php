<?php

declare(strict_types=1);

use App\Contracts\FileScanner;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AssignmentException;
use App\Livewire\Assignments\AssignmentIndex;
use App\Livewire\Assignments\AssignmentShow;
use App\Livewire\Assignments\MyAssignments;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\Upload;
use App\Services\Assignments\AssignmentService;
use App\Services\Assignments\SubmissionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
});

function assignmentRosterSetup(): object
{
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $dept = Department::factory()->create(['code' => 'CS']);
    $otherDept = Department::factory()->create(['code' => 'COM']);

    $bca = Course::factory()->withSemesters()->create(['department_id' => $dept->id, 'code' => 'BCA']);
    $sem1 = $bca->semesters()->where('number', 1)->firstOrFail();

    $divA = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'academic_year_id' => $year->id, 'name' => 'A']);
    $divB = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'academic_year_id' => $year->id, 'name' => 'B']);
    $batchA1 = Batch::factory()->create(['division_id' => $divA->id, 'name' => 'A1']);
    $batchA2 = Batch::factory()->create(['division_id' => $divA->id, 'name' => 'A2']);

    $facultyA = facultyIn($dept, ['name' => 'Faculty A']);
    $facultyB = facultyIn($dept, ['name' => 'Faculty B']);
    $hodCs = hodOf($dept);
    $hodCom = hodOf($otherDept);

    $subject = Subject::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'code' => 'CS101']);

    $allocDivA = SubjectAllocation::factory()->create([
        'academic_year_id' => $year->id,
        'subject_id' => $subject->id,
        'division_id' => $divA->id,
        'batch_id' => null,
        'faculty_id' => $facultyA->faculty->id,
    ]);

    $allocBatchA1 = SubjectAllocation::factory()->create([
        'academic_year_id' => $year->id,
        'subject_id' => $subject->id,
        'division_id' => $divA->id,
        'batch_id' => $batchA1->id,
        'faculty_id' => $facultyA->faculty->id,
    ]);

    $enroll = function (Division $div, StudentStatus $studentStatus = StudentStatus::Active, EnrollmentStatus $enrollStatus = EnrollmentStatus::Active): Student {
        $student = Student::factory()->create([
            'course_id' => $div->course_id,
            'current_semester_id' => $div->semester_id,
            'division_id' => $div->id,
            'academic_year_id' => $div->academic_year_id,
            'status' => $studentStatus,
        ]);

        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $div->academic_year_id,
            'semester_id' => $div->semester_id,
            'division_id' => $div->id,
            'status' => $enrollStatus,
            'enrolled_at' => '2026-06-15',
        ]);

        return $student;
    };

    return (object) compact(
        'year', 'dept', 'otherDept', 'bca', 'sem1', 'divA', 'divB',
        'batchA1', 'batchA2', 'facultyA', 'facultyB', 'hodCs', 'hodCom',
        'subject', 'allocDivA', 'allocBatchA1', 'enroll'
    );
}

it('builds exact roster with batch support and excludes dropped, tc_issued, and promoted enrollments', function () {
    $s = assignmentRosterSetup();
    $service = app(AssignmentService::class);

    $activeA1 = ($s->enroll)($s->divA, StudentStatus::Active, EnrollmentStatus::Active);
    $activeA1->batches()->attach($s->batchA1->id);

    $detainedA2 = ($s->enroll)($s->divA, StudentStatus::Detained, EnrollmentStatus::Detained);
    $detainedA2->batches()->attach($s->batchA2->id);

    $droppedStudent = ($s->enroll)($s->divA, StudentStatus::Dropped, EnrollmentStatus::Active);
    $droppedStudent->batches()->attach($s->batchA1->id);

    $tcStudent = ($s->enroll)($s->divA, StudentStatus::TcIssued, EnrollmentStatus::Active);
    $tcStudent->batches()->attach($s->batchA1->id);

    $promotedEnroll = ($s->enroll)($s->divA, StudentStatus::Active, EnrollmentStatus::Promoted);
    $promotedEnroll->batches()->attach($s->batchA1->id);

    $otherDivStudent = ($s->enroll)($s->divB, StudentStatus::Active, EnrollmentStatus::Active);

    $divAssignment = $service->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'title' => 'Division Homework',
        'due_at' => now()->addDays(3)->toDateTimeString(),
        'max_marks' => 100,
    ], $s->facultyA);

    $batchAssignment = $service->create([
        'subject_allocation_id' => $s->allocBatchA1->id,
        'title' => 'Lab Batch A1 Task',
        'due_at' => now()->addDays(3)->toDateTimeString(),
        'max_marks' => 50,
    ], $s->facultyA);

    $divRosterIds = $service->roster($divAssignment)->pluck('id')->all();
    expect($divRosterIds)->toContain($activeA1->id, $detainedA2->id)
        ->not->toContain($droppedStudent->id, $tcStudent->id, $promotedEnroll->id, $otherDivStudent->id);

    $batchRosterIds = $service->roster($batchAssignment)->pluck('id')->all();
    expect($batchRosterIds)->toBe([$activeA1->id]);

    // Pending overdue calculation ignores future tasks, then counts overdue matching roster/batch only.
    $overdueDiv = Assignment::factory()->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'due_at' => now()->subDay(),
        'created_by' => $s->facultyA->id,
    ]);
    $overdueBatchA1 = Assignment::factory()->create([
        'subject_allocation_id' => $s->allocBatchA1->id,
        'due_at' => now()->subHours(2),
        'created_by' => $s->facultyA->id,
    ]);

    expect($service->pendingCountForStudent($activeA1))->toBe(2)
        ->and($service->pendingCountForStudent($detainedA2))->toBe(1)
        ->and($service->pendingCountForStudent($otherDivStudent))->toBe(0)
        ->and($service->pendingCountForStudent($droppedStudent))->toBe(0);

    // Submitting one drops pending count immediately.
    $pdf = UploadedFile::fake()->create('work.pdf', 100, 'application/pdf');
    Assignment::query()->whereKey($overdueDiv->id)->update(['allow_late' => true]);
    app(SubmissionService::class)->submit($overdueDiv->fresh(), $activeA1, $pdf, $activeA1->user);
    expect($service->pendingCountForStudent($activeA1))->toBe(1);
});

it('enforces create due_at future check, update due_at extension after submission, and delete block once submitted', function () {
    $s = assignmentRosterSetup();
    $service = app(AssignmentService::class);
    $student = ($s->enroll)($s->divA);

    // Past due date on create is rejected
    expect(fn () => $service->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'title' => 'Past Assignment',
        'due_at' => now()->subHour()->toDateTimeString(),
        'max_marks' => 100,
    ], $s->facultyA))->toThrow(AssignmentException::class);

    $originalDue = now()->addDays(5)->startOfMinute();
    $assignment = $service->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'title' => 'Valid Assignment',
        'due_at' => $originalDue->toDateTimeString(),
        'max_marks' => 100,
    ], $s->facultyA);

    // Delete allowed before any submission
    $deletable = $service->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'title' => 'Temp Assignment',
        'due_at' => $originalDue->toDateTimeString(),
        'max_marks' => 50,
    ], $s->facultyA);
    $service->delete($deletable, $s->facultyA);
    expect(Assignment::query()->find($deletable->id))->toBeNull();

    // Student submits
    $file = UploadedFile::fake()->create('ans.pdf', 120, 'application/pdf');
    app(SubmissionService::class)->submit($assignment, $student, $file, $student->user);

    // Delete blocked once submission exists
    expect(fn () => $service->delete($assignment, $s->facultyA))->toThrow(AssignmentException::class);

    // Shortening due_at blocked after submission
    expect(fn () => $service->update($assignment, [
        'title' => 'Valid Assignment',
        'due_at' => $originalDue->copy()->subHour()->toDateTimeString(),
        'max_marks' => 100,
    ], $s->facultyA))->toThrow(AssignmentException::class);

    // Extending due_at succeeds
    $extended = $service->update($assignment, [
        'title' => 'Valid Assignment',
        'due_at' => $originalDue->copy()->addDays(2)->toDateTimeString(),
        'max_marks' => 100,
    ], $s->facultyA);
    expect($extended->due_at->gt($originalDue))->toBeTrue();
});

it('handles submit, before-due replace, late policy, graded lock, and rejects invalid files or scanner failure', function () {
    $s = assignmentRosterSetup();
    $service = app(AssignmentService::class);
    $submissions = app(SubmissionService::class);
    $student = ($s->enroll)($s->divA);
    $otherDivStudent = ($s->enroll)($s->divB);

    // 1. Replace before due date: single row and old file deleted from disk
    $assignment = $service->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'title' => 'Lab 1',
        'due_at' => now()->addDays(2)->toDateTimeString(),
        'max_marks' => 50,
        'allow_late' => false,
    ], $s->facultyA);

    $first = UploadedFile::fake()->create('v1.pdf', 50, 'application/pdf');
    $sub1 = $submissions->submit($assignment, $student, $first, $student->user);
    $firstPath = $sub1->upload->path;
    Storage::disk('local')->assertExists($firstPath);

    $second = UploadedFile::fake()->create('v2.pdf', 60, 'application/pdf');
    $sub2 = $submissions->submit($assignment, $student, $second, $student->user);
    expect($sub2->id)->toBe($sub1->id)
        ->and(AssignmentSubmission::query()->where('assignment_id', $assignment->id)->count())->toBe(1)
        ->and($sub2->is_late)->toBeFalse();
    Storage::disk('local')->assertMissing($firstPath);
    Storage::disk('local')->assertExists($sub2->upload->path);

    // 2. Non-roster student rejected
    expect(fn () => $submissions->submit($assignment, $otherDivStudent, UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'), $otherDivStudent->user))
        ->toThrow(AssignmentException::class);

    // 3. Oversized (> 10MB), wrong extension, or wrong MIME rejected with no orphan files
    $diskBefore = Storage::disk('local')->allFiles();
    expect(fn () => $submissions->submit($assignment, $student, UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf'), $student->user))
        ->toThrow(AssignmentException::class)
        ->and(fn () => $submissions->submit($assignment, $student, UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'), $student->user))
        ->toThrow(AssignmentException::class)
        ->and(fn () => $submissions->submit($assignment, $student, UploadedFile::fake()->create('spoof.pdf', 10, 'text/plain'), $student->user))
        ->toThrow(AssignmentException::class);
    expect(Storage::disk('local')->allFiles())->toBe($diskBefore);

    // 4. Scanner rejection cleans up and throws
    app()->instance(FileScanner::class, new class implements FileScanner
    {
        public function scan(UploadedFile $file): bool
        {
            return false;
        }
    });
    expect(fn () => app(SubmissionService::class)->submit($assignment, $student, UploadedFile::fake()->create('bad.pdf', 20, 'application/pdf'), $student->user))
        ->toThrow(AssignmentException::class);
    expect(Storage::disk('local')->allFiles())->toBe($diskBefore);

    // Restore default NullFileScanner
    app()->instance(FileScanner::class, new class implements FileScanner
    {
        public function scan(UploadedFile $file): bool
        {
            return true;
        }
    });
    $submissions = app(SubmissionService::class);

    // 5. After grading, resubmission even before due date is blocked
    $submissions->grade($sub2, '42.5', 'Good work', $s->facultyA);
    expect(fn () => $submissions->submit($assignment, $student, UploadedFile::fake()->create('v3.pdf', 20, 'application/pdf'), $student->user))
        ->toThrow(AssignmentException::class);

    // 6. Past due with allow_late = false blocks; allow_late = true allows ONCE and sets is_late = true
    $strictPast = Assignment::factory()->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'due_at' => now()->subHour(),
        'allow_late' => false,
        'created_by' => $s->facultyA->id,
    ]);
    expect(fn () => $submissions->submit($strictPast, $student, UploadedFile::fake()->create('late.pdf', 10, 'application/pdf'), $student->user))
        ->toThrow(AssignmentException::class);

    $latePast = Assignment::factory()->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'due_at' => now()->subHour(),
        'allow_late' => true,
        'created_by' => $s->facultyA->id,
    ]);
    $lateSub = $submissions->submit($latePast, $student, UploadedFile::fake()->create('late1.pdf', 10, 'application/pdf'), $student->user);
    expect($lateSub->is_late)->toBeTrue();
    expect(fn () => $submissions->submit($latePast, $student, UploadedFile::fake()->create('late2.pdf', 10, 'application/pdf'), $student->user))
        ->toThrow(AssignmentException::class);
});

it('enforces authorization, parent read-only view, marks validation, and hides marks until graded', function () {
    $s = assignmentRosterSetup();
    $service = app(AssignmentService::class);
    $submissions = app(SubmissionService::class);

    $studentA = ($s->enroll)($s->divA);
    $studentB = ($s->enroll)($s->divA);
    $otherStudent = ($s->enroll)($s->divB);

    $parentUser = userWithRole(RoleName::Parent);
    Guardian::factory()->create(['user_id' => $parentUser->id])->students()->attach($studentA->id, ['is_primary' => true]);

    $assignment = $service->create([
        'subject_allocation_id' => $s->allocDivA->id,
        'title' => 'SQL Queries <script>alert(1)</script>',
        'description' => 'Read brief carefully. <script>alert(9)</script>',
        'due_at' => now()->addDays(4)->toDateTimeString(),
        'max_marks' => 50,
    ], $s->facultyA);

    $subA = $submissions->submit($assignment, $studentA, UploadedFile::fake()->create('a.pdf', 20, 'application/pdf'), $studentA->user);

    // Other faculty gets 403 viewing, editing, downloading, or grading Faculty A's assignment
    $this->actingAs($s->facultyB)->get(route('assignments.show', $assignment))->assertForbidden();
    $this->actingAs($s->facultyB)->get(route('assignments.submission.download', $subA))->assertForbidden();

    Livewire::actingAs($s->facultyB)->test(AssignmentIndex::class)
        ->call('edit', $assignment->id)
        ->assertForbidden();

    expect(fn () => $submissions->grade($subA, 40, 'Nope', $s->facultyB))->toThrow(AssignmentException::class);

    // Other student gets 403 downloading Student A's submission
    $this->actingAs($studentB->user)->get(route('assignments.submission.download', $subA))->assertForbidden();

    // Admin and own HOD can view read-only; unrelated HOD gets 403
    $admin = userWithRole(RoleName::Admin);
    $this->actingAs($admin)->get(route('assignments.show', $assignment))->assertOk();
    $this->actingAs($s->hodCs)->get(route('assignments.show', $assignment))->assertOk();
    $this->actingAs($s->hodCom)->get(route('assignments.show', $assignment))->assertForbidden();

    // Parent sees linked child's assignments read-only and cannot tamper student_id or upload
    $this->actingAs($parentUser)
        ->get(route('assignments.me'))
        ->assertOk()
        ->assertSee('SQL Queries')
        ->assertDontSee('<script>alert(9)</script>', false)
        ->assertDontSee('Resubmit');

    $this->actingAs($parentUser)->get(route('assignments.me', ['student_id' => $otherStudent->id]))->assertForbidden();
    $this->actingAs($parentUser)->get(route('assignments.submission.download', $subA))->assertOk();

    // Before grading: student view must not show marks badge / feedback
    Livewire::actingAs($studentA->user)->test(MyAssignments::class)
        ->assertSee('Submitted')
        ->assertDontSee('Marks:');

    // Marks validation rejects > max, < 0, and > 2 decimal places
    expect(fn () => $submissions->grade($subA, '50.01', null, $s->facultyA))->toThrow(AssignmentException::class)
        ->and(fn () => $submissions->grade($subA, '-1', null, $s->facultyA))->toThrow(AssignmentException::class)
        ->and(fn () => $submissions->grade($subA, '10.123', null, $s->facultyA))->toThrow(AssignmentException::class);

    // Faculty grades via Livewire cleanly
    Livewire::actingAs($s->facultyA)->test(AssignmentShow::class, ['assignment' => $assignment])
        ->call('openGrade', $subA->id)
        ->set('marks', '44.5')
        ->set('feedback', 'Well structured')
        ->call('saveGrade')
        ->assertHasNoErrors();

    $graded = $subA->fresh();
    expect($graded->marks)->toBe('44.50')
        ->and($graded->graded_at)->not->toBeNull()
        ->and($graded->graded_by)->toBe($s->facultyA->id);

    Livewire::actingAs($studentA->user)->test(MyAssignments::class)
        ->assertSee('Graded')
        ->assertSee('44.50 / 50')
        ->assertSee('Well structured');
});
