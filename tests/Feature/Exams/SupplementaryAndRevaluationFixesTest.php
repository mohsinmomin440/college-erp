<?php

declare(strict_types=1);

use App\Actions\Exams\ComputeResultsAction;
use App\Actions\Exams\PublishResultsAction;
use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\ResultStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\ExamException;
use App\Models\AcademicYear;
use App\Models\CertificateRequest;
use App\Models\CgpaSnapshot;
use App\Models\Exam;
use App\Models\GradeScale;
use App\Models\HallTicket;
use App\Models\MarkSheet;
use App\Models\Result;
use App\Models\Room;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Certificates\CertificateService;
use App\Services\Exams\ExamScheduleService;
use App\Services\Exams\ExamService;
use App\Services\Exams\HallTicketService;
use App\Services\Exams\MarksService;
use App\Services\Exams\RevaluationService;
use Database\Seeders\GradeScaleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
 * Review fixes for Phase 5:
 *  - supplementary exams reach ATKT students who were promoted, also in a later year;
 *  - revaluation re-grades only the revalued subject and follows into a later
 *    supplementary result (and so into CGPA); absent papers cannot be revalued;
 *  - dropped students get no result; certificate PDFs are cleaned up on rollback;
 *  - the marks import page escapes subject names.
 */

beforeEach(function (): void {
    seedRoles();
    Notification::fake();
    $this->seed(GradeScaleSeeder::class);
    $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

    $this->setup = admissionSetup();
    $this->admin = userWithRole(RoleName::Admin);
    $this->hod = hodOf($this->setup->department);
    $this->facultyA = facultyIn($this->setup->department, ['name' => 'Faculty A']);
    $this->facultyB = facultyIn($this->setup->department, ['name' => 'Faculty B']);

    $rules = ['internal_max' => 30, 'external_max' => 70, 'internal_pass' => 12, 'external_pass' => 28, 'total_pass' => 40];
    $this->s1 = Subject::factory()->create([...$rules, 'course_id' => $this->setup->course->id, 'semester_id' => $this->setup->semester->id, 'code' => 'BCA-101', 'credits' => 4]);
    $this->s2 = Subject::factory()->create([...$rules, 'course_id' => $this->setup->course->id, 'semester_id' => $this->setup->semester->id, 'code' => 'BCA-102', 'credits' => 3]);

    foreach ([[$this->s1, $this->facultyA], [$this->s2, $this->facultyB]] as [$subject, $faculty]) {
        SubjectAllocation::factory()->create([
            'academic_year_id' => $this->setup->year->id,
            'subject_id' => $subject->id,
            'division_id' => $this->setup->division->id,
            'faculty_id' => $faculty->faculty->id,
        ]);
    }

    $this->student1 = Student::factory()->create(['division_id' => $this->setup->division->id, 'enrollment_no' => '2026BCA0001']);
    $this->student2 = Student::factory()->create(['division_id' => $this->setup->division->id, 'enrollment_no' => '2026BCA0002']);

    foreach ([$this->student1, $this->student2] as $student) {
        $student->user->forceFill(['status' => UserStatus::Active])->save();
        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $this->setup->year->id,
            'semester_id' => $this->setup->semester->id,
            'division_id' => $this->setup->division->id,
            'status' => EnrollmentStatus::Active,
        ]);
    }
});

/**
 * Creates an exam with the given papers and moves it to Scheduled.
 *
 * @param  list<array{0: Subject, 1: string}>  $papers  [subject, date]
 */
function fxScheduledExam(object $ctx, ExamType $type, AcademicYear $year, string $from, string $to, array $papers, ?Room $room = null): Exam
{
    $exams = app(ExamService::class);
    $exam = $exams->save(null, [
        'academic_year_id' => $year->id,
        'semester_id' => $ctx->setup->semester->id,
        'name' => 'BCA Sem 1 '.$type->label(),
        'type' => $type->value,
        'start_date' => $from,
        'end_date' => $to,
    ], $ctx->admin);

    foreach ($papers as [$subject, $date]) {
        app(ExamScheduleService::class)->save($exam, null, [
            'subject_id' => $subject->id, 'date' => $date, 'start_time' => '10:00', 'end_time' => '13:00', 'room_id' => $room?->id,
        ]);
    }

    return $exams->transition($exam, ExamStatus::Scheduled, $ctx->admin);
}

/**
 * Enters marks for every roster student of every sheet, verifies, computes and publishes.
 *
 * @param  array<int, array<int, array{0: string|null, 1: string|null, 2: bool}>>  $scores  [student id][subject id] => [internal, external, absent]
 */
function fxEnterAndPublish(object $ctx, Exam $exam, array $scores): void
{
    $marks = app(MarksService::class);

    foreach (MarkSheet::query()->where('exam_id', $exam->id)->get() as $sheet) {
        foreach ($marks->roster($sheet) as $student) {
            [$internal, $external, $absent] = $scores[$student->id][$sheet->subject_id];
            $marks->saveRow($sheet, $student->id, $internal, $external, $absent, $ctx->facultyA);
        }

        $marks->submit($sheet, $ctx->facultyA);
        $marks->verify($sheet, $ctx->hod);
    }

    app(ExamService::class)->transition($exam, ExamStatus::Verification, $ctx->admin);
    app(ComputeResultsAction::class)->execute($exam);
    app(PublishResultsAction::class)->execute($exam, $ctx->admin);
}

/** Regular exam: student 1 passes everything, student 2 fails BCA-101 (ATKT) and scores 60 in BCA-102. */
function fxPublishRegularWithAtkt(object $ctx, array $overrides = []): Exam
{
    $exam = fxScheduledExam($ctx, ExamType::External, $ctx->setup->year, '2026-11-10', '2026-11-25', [
        [$ctx->s1, '2026-11-12'], [$ctx->s2, '2026-11-14'],
    ]);
    app(ExamService::class)->transition($exam, ExamStatus::MarksEntry, $ctx->admin);

    fxEnterAndPublish($ctx, $exam, array_replace_recursive([
        $ctx->student1->id => [$ctx->s1->id => ['25', '57', false], $ctx->s2->id => ['25', '50', false]],
        $ctx->student2->id => [$ctx->s1->id => ['20', '15', false], $ctx->s2->id => ['20', '40', false]],
    ], $overrides));

    return $exam->refresh();
}

/** What PromoteStudentsAction does to an ATKT student's Sem 1 enrollment. */
function fxPromote(Student $student): void
{
    StudentEnrollment::query()->where('student_id', $student->id)->update(['status' => EnrollmentStatus::Promoted->value]);
}

it('gives a promoted ATKT student a supplementary hall ticket, mark sheet and result', function (): void {
    fxPublishRegularWithAtkt($this);
    fxPromote($this->student2);
    $this->travelTo(Carbon::parse('2026-11-20 10:00:00'));

    // Room capacity counts only the students who failed the subject (1), not the semester.
    $room = Room::factory()->create(['capacity' => 1]);
    $supp = fxScheduledExam($this, ExamType::Supplementary, $this->setup->year, '2026-12-01', '2026-12-10', [[$this->s1, '2026-12-02']], $room);

    $tickets = app(HallTicketService::class)->generate($supp);
    expect($tickets['created'])->toBe(1)
        ->and(HallTicket::query()->where('exam_id', $supp->id)->pluck('student_id')->all())->toBe([$this->student2->id]);

    app(ExamService::class)->transition($supp, ExamStatus::MarksEntry, $this->admin);
    $sheet = MarkSheet::query()->where('exam_id', $supp->id)->sole();

    expect($sheet->division_id)->toBe($this->setup->division->id)
        ->and(app(MarksService::class)->roster($sheet)->pluck('id')->all())->toBe([$this->student2->id])
        ->and($this->facultyA->can('enter', $sheet))->toBeTrue()
        ->and($this->facultyB->can('enter', $sheet))->toBeFalse();

    fxEnterAndPublish($this, $supp, [$this->student2->id => [$this->s1->id => ['20', '40', false]]]);

    $result = Result::query()->with('subjects')->where('exam_id', $supp->id)->sole();
    expect($result->student_id)->toBe($this->student2->id)
        ->and($result->result_status)->toBe(ResultStatus::Pass)
        ->and($result->subjects->firstWhere('subject_id', $this->s1->id)->attempt_no)->toBe(2)
        ->and((string) $result->sgpa)->toBe('7.00'); // (4×7 + 3×7) / 7

    expect((string) CgpaSnapshot::query()->where('student_id', $this->student2->id)->sole()->cgpa)->toBe('7.00');
});

it('runs a supplementary exam in the next academic year on the division the student sat the semester in', function (): void {
    fxPublishRegularWithAtkt($this);
    fxPromote($this->student2);
    $nextYear = AcademicYear::factory()->startingIn(2027)->create();

    $supp = fxScheduledExam($this, ExamType::Supplementary, $nextYear, '2027-07-01', '2027-07-10', [[$this->s1, '2027-07-02']]);
    expect(app(HallTicketService::class)->generate($supp)['created'])->toBe(1);

    app(ExamService::class)->transition($supp, ExamStatus::MarksEntry, $this->admin);
    $sheet = MarkSheet::query()->where('exam_id', $supp->id)->sole();

    expect($sheet->division_id)->toBe($this->setup->division->id)
        ->and($this->facultyA->can('enter', $sheet))->toBeTrue()
        ->and(MarkSheet::query()->visibleTo($this->facultyA)->whereKey($sheet->id)->exists())->toBeTrue();

    fxEnterAndPublish($this, $supp, [$this->student2->id => [$this->s1->id => ['20', '40', false]]]);

    expect(Result::query()->where('exam_id', $supp->id)->sole()->result_status)->toBe(ResultStatus::Pass);
});

it('leaves dropped students out of the supplementary exam', function (): void {
    fxPublishRegularWithAtkt($this, [$this->student1->id => [$this->s1->id => ['20', '15', false]]]); // both fail BCA-101
    fxPromote($this->student2);
    $this->student1->forceFill(['status' => StudentStatus::Dropped])->save();

    $supp = fxScheduledExam($this, ExamType::Supplementary, $this->setup->year, '2026-12-01', '2026-12-10', [[$this->s1, '2026-12-02']]);
    app(HallTicketService::class)->generate($supp);
    app(ExamService::class)->transition($supp, ExamStatus::MarksEntry, $this->admin);

    expect(HallTicket::query()->where('exam_id', $supp->id)->pluck('student_id')->all())->toBe([$this->student2->id])
        ->and(app(MarksService::class)->roster(MarkSheet::query()->where('exam_id', $supp->id)->sole())->pluck('id')->all())
        ->toBe([$this->student2->id]);
});

it('carries a revaluation into the later supplementary result and CGPA, re-grading only that subject', function (): void {
    $regular = fxPublishRegularWithAtkt($this);
    $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));

    $supp = fxScheduledExam($this, ExamType::Supplementary, $this->setup->year, '2026-12-01', '2026-12-10', [[$this->s1, '2026-12-02']]);
    app(ExamService::class)->transition($supp, ExamStatus::MarksEntry, $this->admin);
    fxEnterAndPublish($this, $supp, [$this->student2->id => [$this->s1->id => ['20', '40', false]]]);

    $suppResult = Result::query()->where('exam_id', $supp->id)->sole();
    expect((string) $suppResult->sgpa)->toBe('7.00');

    // The grade scale changes after publish: B+ is now worth 6.50. Subjects that are
    // not revalued must keep the grade point they were published with.
    $this->travelTo(Carbon::parse('2026-11-17 10:00:00'));
    GradeScale::query()->where('grade', 'B+')->firstOrFail()->forceFill(['grade_point' => '6.50'])->save();

    $regularResult = Result::query()->where('exam_id', $regular->id)->where('student_id', $this->student2->id)->sole();
    $request = app(RevaluationService::class)->request($regularResult, $this->s2->id, 'Totalling error', $this->student2->user);
    app(RevaluationService::class)->complete($request, '55', 'Re-totalled', $this->hod); // 20 + 55 = 75 → A (8)

    $regularResult = $regularResult->fresh(['subjects']);
    expect($regularResult->subjects->firstWhere('subject_id', $this->s2->id)->grade)->toBe('A')
        ->and($regularResult->subjects->firstWhere('subject_id', $this->s1->id)->grade)->toBe('F')
        ->and((string) $regularResult->sgpa)->toBe('3.43'); // (4×0 + 3×8) / 7

    $suppResult = $suppResult->fresh(['subjects']);
    $s1Row = $suppResult->subjects->firstWhere('subject_id', $this->s1->id);
    expect($suppResult->subjects->firstWhere('subject_id', $this->s2->id)->grade)->toBe('A')
        ->and((string) $s1Row->grade_point)->toBe('7.00') // published B+ kept, not the new 6.50
        ->and($s1Row->attempt_no)->toBe(2)
        ->and((string) $suppResult->sgpa)->toBe('7.43') // (4×7 + 3×8) / 7 = 7.428…
        ->and($suppResult->revised_at)->not->toBeNull();

    expect((string) CgpaSnapshot::query()->where('student_id', $this->student2->id)->sole()->cgpa)->toBe('7.43');

    // The other student's result is untouched.
    expect(Result::query()->where('exam_id', $regular->id)->where('student_id', $this->student1->id)->sole()->revised_at)->toBeNull();
});

it('refuses revaluation of a paper the student was absent in', function (): void {
    $regular = fxPublishRegularWithAtkt($this, [$this->student2->id => [$this->s2->id => ['20', null, true]]]);
    $result = Result::query()->where('exam_id', $regular->id)->where('student_id', $this->student2->id)->sole();

    expect(fn () => app(RevaluationService::class)->request($result, $this->s2->id, 'Please recheck', $this->student2->user))
        ->toThrow(ExamException::class, 'absent');
});

it('does not compute or publish a result for a student dropped after marks entry', function (): void {
    $exam = fxScheduledExam($this, ExamType::External, $this->setup->year, '2026-11-10', '2026-11-25', [[$this->s1, '2026-11-12']]);
    app(ExamService::class)->transition($exam, ExamStatus::MarksEntry, $this->admin);
    $marks = app(MarksService::class);
    $sheet = MarkSheet::query()->where('exam_id', $exam->id)->sole();

    foreach ([$this->student1, $this->student2] as $student) {
        $marks->saveRow($sheet, $student->id, '25', '50', false, $this->facultyA);
    }
    $marks->submit($sheet, $this->facultyA);
    $marks->verify($sheet, $this->hod);
    app(ExamService::class)->transition($exam, ExamStatus::Verification, $this->admin);

    app(ComputeResultsAction::class)->execute($exam);
    expect(Result::query()->where('exam_id', $exam->id)->count())->toBe(2);

    // Dropped between compute and publish: the stale result is removed, not published.
    $this->student2->forceFill(['status' => StudentStatus::Dropped])->save();
    expect(app(PublishResultsAction::class)->execute($exam, $this->admin))->toBe(1)
        ->and(Result::query()->where('exam_id', $exam->id)->pluck('student_id')->all())->toBe([$this->student1->id]);
});

it('deletes the stored certificate PDF when issuing rolls back', function (): void {
    Storage::fake('local');
    $certificates = app(CertificateService::class);
    $request = $certificates->request($this->student1, CertificateType::Bonafide, 'Bank account', $this->student1->user);
    $certificates->approve($request, $this->admin);

    // Fail the step right after the PDF is written.
    CertificateRequest::updating(function (CertificateRequest $model): void {
        if ($model->isDirty('pdf_upload_id')) {
            throw new RuntimeException('Simulated failure after storing the PDF.');
        }
    });

    expect(fn () => $certificates->issue($request, $this->admin))->toThrow(RuntimeException::class);

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and($request->fresh()->status)->toBe(CertificateStatus::Approved)
        ->and($request->fresh()->certificate_no)->toBeNull();
});

it('escapes the subject name on the marks import page', function (): void {
    $this->s1->forceFill(['name' => '<script>alert(1)</script>'])->save();
    $exam = fxScheduledExam($this, ExamType::External, $this->setup->year, '2026-11-10', '2026-11-25', [[$this->s1, '2026-11-12']]);
    app(ExamService::class)->transition($exam, ExamStatus::MarksEntry, $this->admin);
    $sheet = MarkSheet::query()->where('exam_id', $exam->id)->sole();

    $this->actingAs($this->facultyA)
        ->get(route('marks.import', $sheet))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});
