<?php

declare(strict_types=1);

use App\Actions\Exams\ComputeResultsAction;
use App\Actions\Exams\PublishResultsAction;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\ImportMode;
use App\Enums\MarkStatus;
use App\Enums\ResultStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Exceptions\Domain\ExamException;
use App\Exceptions\Domain\MarksException;
use App\Exceptions\Domain\ResultAlreadyPublishedException;
use App\Exceptions\Domain\StaffActionNotAllowedException;
use App\Imports\MarksImport;
use App\Jobs\ComputeResultsJob;
use App\Livewire\Exams\ExamShow;
use App\Livewire\Exams\MarkSheetEditor;
use App\Livewire\Exams\MyResults;
use App\Models\CgpaSnapshot;
use App\Models\Exam;
use App\Models\MarkRevision;
use App\Models\MarkSheet;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Notifications\MarksVerifiedNotification;
use App\Notifications\ResultsPublishedNotification;
use App\Services\Accounts\AccountService;
use App\Services\Core\BulkImportService;
use App\Services\Exams\ExamScheduleService;
use App\Services\Exams\ExamService;
use App\Services\Exams\MarksheetService;
use App\Services\Exams\MarksService;
use App\Support\VerificationToken;
use Database\Seeders\GradeScaleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;

beforeEach(function (): void {
    seedRoles();
    $this->seed(GradeScaleSeeder::class);
    $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

    $this->setup = admissionSetup();
    $this->admin = userWithRole(RoleName::Admin);
    $this->hod = hodOf($this->setup->department);
    $this->facultyA = facultyIn($this->setup->department, ['name' => 'Faculty A']);
    $this->facultyB = facultyIn($this->setup->department, ['name' => 'Faculty B']);

    $this->s1 = Subject::factory()->create([
        'course_id' => $this->setup->course->id,
        'semester_id' => $this->setup->semester->id,
        'code' => 'BCA-101',
        'credits' => 4,
        'internal_max' => 30,
        'external_max' => 70,
        'internal_pass' => 12,
        'external_pass' => 28,
        'total_pass' => 40,
    ]);
    $this->s2 = Subject::factory()->create([
        'course_id' => $this->setup->course->id,
        'semester_id' => $this->setup->semester->id,
        'code' => 'BCA-102',
        'credits' => 3,
        'internal_max' => 30,
        'external_max' => 70,
        'internal_pass' => 12,
        'external_pass' => 28,
        'total_pass' => 40,
    ]);

    SubjectAllocation::factory()->create([
        'academic_year_id' => $this->setup->year->id,
        'subject_id' => $this->s1->id,
        'division_id' => $this->setup->division->id,
        'faculty_id' => $this->facultyA->faculty->id,
    ]);
    SubjectAllocation::factory()->create([
        'academic_year_id' => $this->setup->year->id,
        'subject_id' => $this->s2->id,
        'division_id' => $this->setup->division->id,
        'faculty_id' => $this->facultyB->faculty->id,
    ]);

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

function createExternalExamInMarksEntry(object $ctx): Exam
{
    $exams = app(ExamService::class);
    $schedules = app(ExamScheduleService::class);
    $exam = $exams->save(null, [
        'academic_year_id' => $ctx->setup->year->id,
        'semester_id' => $ctx->setup->semester->id,
        'name' => 'BCA Sem 1 External',
        'type' => ExamType::External->value,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-25',
    ], $ctx->admin);
    $schedules->save($exam, null, ['subject_id' => $ctx->s1->id, 'date' => '2026-11-12', 'start_time' => '10:00', 'end_time' => '13:00']);
    $schedules->save($exam, null, ['subject_id' => $ctx->s2->id, 'date' => '2026-11-14', 'start_time' => '10:00', 'end_time' => '13:00']);
    $exams->transition($exam, ExamStatus::Scheduled, $ctx->admin);

    return $exams->transition($exam, ExamStatus::MarksEntry, $ctx->admin);
}

it('validates marks entry rules, enforces faculty/HOD authorization, supports return/reopen revisions and blocks faculty deactivation (mandatory 10)', function (): void {
    Notification::fake();
    $exam = createExternalExamInMarksEntry($this);
    $marks = app(MarksService::class);

    $sheet1 = MarkSheet::query()->where('exam_id', $exam->id)->where('subject_id', $this->s1->id)->firstOrFail();
    $sheet2 = MarkSheet::query()->where('exam_id', $exam->id)->where('subject_id', $this->s2->id)->firstOrFail();

    // Faculty B gets 403 on Faculty A's sheet
    Livewire::actingAs($this->facultyB)->test(MarkSheetEditor::class, ['sheet' => $sheet1])->assertForbidden();

    // Faculty A cannot deactivate while having unverified marks
    expect(fn () => app(AccountService::class)->deactivate($this->facultyA, $this->admin))
        ->toThrow(StaffActionNotAllowedException::class, 'unverified mark sheet');

    // Validation rejections
    expect(fn () => $marks->saveRow($sheet1, $this->student1->id, '31', '50', false, $this->facultyA))->toThrow(MarksException::class, 'exceed 30')
        ->and(fn () => $marks->saveRow($sheet1, $this->student1->id, '-1', '50', false, $this->facultyA))->toThrow(MarksException::class, 'negative')
        ->and(fn () => $marks->saveRow($sheet1, $this->student1->id, '25.123', '50', false, $this->facultyA))->toThrow(MarksException::class, '2 decimal')
        ->and(fn () => $marks->saveRow($sheet1, $this->student1->id, '25', '50', true, $this->facultyA))->toThrow(MarksException::class, 'Absent students cannot have external marks');

    // Non-roster student rejected
    $outsider = Student::factory()->create();
    expect(fn () => $marks->saveRow($sheet1, $outsider->id, '20', '50', false, $this->facultyA))->toThrow(MarksException::class, 'not on the roster');

    // Absent in external with internal marks entered is accepted
    $rowAbsent = $marks->saveRow($sheet1, $this->student2->id, '22', null, true, $this->facultyA);
    expect($rowAbsent->internal_marks)->toBe('22.00')->and($rowAbsent->external_marks)->toBeNull()->and($rowAbsent->is_absent)->toBeTrue();

    // Optimistic locking detects stale sheet timestamp
    $staleAt = $sheet1->fresh()->updated_at->copy()->subMinute()->format('Y-m-d H:i:s.u');
    expect(fn () => $marks->saveRow($sheet1, $this->student1->id, '25', '55', false, $this->facultyA, $staleAt))
        ->toThrow(MarksException::class, 'modified in another tab');

    $marks->saveRow($sheet1, $this->student1->id, '25', '55', false, $this->facultyA);
    $marks->submit($sheet1, $this->facultyA);

    // Faculty edit after submit is blocked
    expect(fn () => $marks->saveRow($sheet1, $this->student1->id, '26', '55', false, $this->facultyA))
        ->toThrow(MarksException::class, 'Submitted');

    // HOD returns sheet → faculty can edit again
    $marks->returnSheet($sheet1, 'Check question 4 totaling', $this->hod);
    $marks->saveRow($sheet1, $this->student1->id, '26', '55', false, $this->facultyA);
    $marks->submit($sheet1, $this->facultyA);

    // HOD verifies → Admin notified
    $marks->verify($sheet1, $this->hod);
    Notification::assertSentTo($this->admin, MarksVerifiedNotification::class);

    // Faculty edit after verify is blocked
    expect(fn () => $marks->saveRow($sheet1, $this->student1->id, '27', '55', false, $this->facultyA))
        ->toThrow(MarksException::class, 'Verified');

    // Reopen needs a reason; subsequent edit writes mark_revisions
    expect(fn () => $marks->reopen($sheet1, 'no', $this->hod))->toThrow(MarksException::class, 'reason');
    $marks->reopen($sheet1, 'Re-checking paper 1', $this->hod);
    $marks->saveRow($sheet1, $this->student1->id, '27', '57', false, $this->facultyA);

    $revision = MarkRevision::query()->sole();
    expect($revision->reason)->toBe('Re-checking paper 1')
        ->and($revision->old_values['external_marks'])->toBe('55.00')
        ->and($revision->new_values['external_marks'])->toBe('57.00');

    $marks->submit($sheet1, $this->facultyA);
    $marks->verify($sheet1, $this->hod);

    // Complete sheet 2 as well
    $marks->saveRow($sheet2, $this->student1->id, '18', '40', false, $this->facultyB);
    $marks->saveRow($sheet2, $this->student2->id, '20', '42', false, $this->facultyB);
    $marks->submit($sheet2, $this->facultyB);
    $marks->verify($sheet2, $this->hod);

    app(ExamService::class)->transition($exam, ExamStatus::Verification, $this->admin);
    app(ComputeResultsAction::class)->execute($exam);

    // HOD cannot publish (403)
    Livewire::actingAs($this->hod)->test(ExamShow::class, ['exam' => $exam])->call('publishResults')->assertForbidden();
});

it('handles late-added students, blocks publish when missing or stale, computes idempotently, and hides unpublished/withheld results (mandatory 10 & 15)', function (): void {
    Notification::fake();
    $exam = createExternalExamInMarksEntry($this);
    $marks = app(MarksService::class);
    $compute = app(ComputeResultsAction::class);
    $publish = app(PublishResultsAction::class);

    $sheet1 = MarkSheet::query()->where('exam_id', $exam->id)->where('subject_id', $this->s1->id)->firstOrFail();
    $sheet2 = MarkSheet::query()->where('exam_id', $exam->id)->where('subject_id', $this->s2->id)->firstOrFail();

    $marks->saveRow($sheet1, $this->student1->id, '25', '57', false, $this->facultyA);
    $marks->saveRow($sheet1, $this->student2->id, '22', null, true, $this->facultyA);
    $marks->submit($sheet1, $this->facultyA);
    $marks->verify($sheet1, $this->hod);

    $marks->saveRow($sheet2, $this->student1->id, '18', '40', false, $this->facultyB);
    $marks->saveRow($sheet2, $this->student2->id, '20', '42', false, $this->facultyB);
    $marks->submit($sheet2, $this->facultyB);
    $marks->verify($sheet2, $this->hod);

    app(ExamService::class)->transition($exam, ExamStatus::Verification, $this->admin);

    // Idempotent compute (3×)
    $compute->execute($exam);
    $compute->execute($exam);
    app()->call([new ComputeResultsJob($exam), 'handle']);
    expect(Result::query()->where('exam_id', $exam->id)->count())->toBe(2);

    $result1 = Result::query()->where('exam_id', $exam->id)->where('student_id', $this->student1->id)->firstOrFail();
    $result2 = Result::query()->where('exam_id', $exam->id)->where('student_id', $this->student2->id)->firstOrFail();

    // Student CANNOT see unpublished result anywhere (list, PDF, verify URL)
    $this->actingAs($this->student1->user)->get(route('results.me'))->assertOk()->assertDontSee('82.00');
    $this->actingAs($this->student1->user)->get(route('results.marksheet', $result1))->assertForbidden();
    $this->get(VerificationToken::url(VerificationToken::PURPOSE_RESULT, $result1->verification_id))->assertNotFound();

    // Late-added student after verify blocks publish until reopened & entered
    $lateStudent = Student::factory()->create(['division_id' => $this->setup->division->id, 'enrollment_no' => '2026BCA0099']);
    StudentEnrollment::query()->create([
        'student_id' => $lateStudent->id,
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'division_id' => $this->setup->division->id,
        'status' => EnrollmentStatus::Active,
    ]);
    expect(fn () => $publish->execute($exam, $this->admin))->toThrow(ExamException::class, '2026BCA0099');

    // Reopen, enter late student's marks, re-verify → publish blocked because compute is stale
    $marks->reopen($sheet1, 'Late admission added', $this->hod);
    $marks->saveRow($sheet1, $lateStudent->id, '20', '50', false, $this->facultyA);
    $marks->submit($sheet1, $this->facultyA);
    $marks->verify($sheet1, $this->hod);

    $marks->reopen($sheet2, 'Late admission added', $this->hod);
    $marks->saveRow($sheet2, $lateStudent->id, '20', '50', false, $this->facultyB);
    $marks->submit($sheet2, $this->facultyB);
    $marks->verify($sheet2, $this->hod);

    expect(fn () => $publish->execute($exam, $this->admin))->toThrow(ExamException::class, 'compute');

    // Re-compute, withhold student2, then publish
    $compute->execute($exam);
    $compute->withhold($result2, 'Pending disciplinary inquiry', $this->admin);

    $published = $publish->execute($exam, $this->admin);
    expect($published)->toBe(3)
        ->and($exam->fresh()->status)->toBe(ExamStatus::Published)
        ->and($publish->execute($exam, $this->admin))->toBe(0); // idempotent publish

    // Compute after publish throws ResultAlreadyPublishedException
    expect(fn () => $compute->execute($exam))->toThrow(ResultAlreadyPublishedException::class);

    // Notification sent to student1 (not withheld student2)
    Notification::assertSentTo($this->student1->user, ResultsPublishedNotification::class);
    Notification::assertNotSentTo($this->student2->user, ResultsPublishedNotification::class);

    // Student1 can now see result, download PDF (%PDF), and verify token returns 200; withheld student2 still hidden & 404
    $this->flushSession();
    Livewire::actingAs($this->student1->user)->test(MyResults::class)->assertSee($result1->sgpa);
    $this->actingAs($this->student1->user)->get(route('results.marksheet', $result1))->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(app(MarksheetService::class)->content($result1->fresh()))->toStartWith('%PDF');

    $validVerifyUrl = VerificationToken::url(VerificationToken::PURPOSE_RESULT, $result1->verification_id);
    $this->get($validVerifyUrl)->assertOk()->assertSee($this->student1->enrollment_no)->assertSee((string) $result1->sgpa);

    // Mandatory 15: forged/edited/other-purpose/numeric/withheld tokens → 404
    $this->get('/verify/result/12345')->assertNotFound();
    $this->get('/verify/result/'.substr($validVerifyUrl, strrpos($validVerifyUrl, '/') + 1).'x')->assertNotFound();
    $this->get('/verify/result/'.VerificationToken::make(VerificationToken::PURPOSE_CERTIFICATE, $result1->verification_id))->assertNotFound();
    $this->get(VerificationToken::url(VerificationToken::PURPOSE_RESULT, $result2->verification_id))->assertNotFound();
    $this->flushSession();
    $this->actingAs($this->student2->user)->get(route('results.marksheet', $result2))->assertForbidden();

    // CGPA snapshot was created
    expect(CgpaSnapshot::query()->where('student_id', $this->student1->id)->where('semester_id', $this->setup->semester->id)->exists())->toBeTrue();
});

it('imports marks from Excel with all-or-nothing validation and clears backlog via supplementary exam', function (): void {
    $exam = createExternalExamInMarksEntry($this);
    $marks = app(MarksService::class);
    $sheet1 = MarkSheet::query()->where('exam_id', $exam->id)->where('subject_id', $this->s1->id)->firstOrFail();

    // Bad CSV (above max + absent with external + unknown enrollment) → all-or-nothing saves 0
    $badCsv = tempnam(sys_get_temp_dir(), 'marks_bad_');
    file_put_contents($badCsv, implode("\n", [
        'enrollment_no,name,internal,external,absent',
        '2026BCA0001,Student 1,35,50,N',
        '2026BCA0002,Student 2,20,40,Y',
        'UNKNOWN999,Ghost,20,40,N',
    ]));

    $badResult = app(BulkImportService::class)->run(
        new MarksImport($sheet1, $this->facultyA, $marks),
        $badCsv,
        ImportMode::AllOrNothing,
        dryRun: false,
        readerType: ExcelFormat::CSV,
    );
    @unlink($badCsv);

    expect($badResult->aborted)->toBeTrue()->and($badResult->imported)->toBe(0)->and($badResult->errors)->toHaveKeys([2, 3, 4]);

    // Good CSV (student1 passes, student2 fails external with 15 < 28)
    $goodCsv = tempnam(sys_get_temp_dir(), 'marks_good_');
    file_put_contents($goodCsv, implode("\n", [
        'enrollment_no,name,internal,external,absent',
        '2026BCA0001,Student 1,25,57,N',
        '2026BCA0002,Student 2,20,15,N',
    ]));

    $goodResult = app(BulkImportService::class)->run(
        new MarksImport($sheet1, $this->facultyA, $marks),
        $goodCsv,
        ImportMode::AllOrNothing,
        dryRun: false,
        readerType: ExcelFormat::CSV,
    );
    @unlink($goodCsv);

    expect($goodResult->imported)->toBe(2)->and($goodResult->errors)->toBe([]);

    // Verify both sheets, compute & publish Sem 1 External
    $sheet2 = MarkSheet::query()->where('exam_id', $exam->id)->where('subject_id', $this->s2->id)->firstOrFail();
    $marks->saveRow($sheet2, $this->student1->id, '18', '40', false, $this->facultyB);
    $marks->saveRow($sheet2, $this->student2->id, '20', '42', false, $this->facultyB);
    $marks->submit($sheet1, $this->facultyA);
    $marks->submit($sheet2, $this->facultyB);
    $marks->verify($sheet1, $this->hod);
    $marks->verify($sheet2, $this->hod);

    app(ExamService::class)->transition($exam, ExamStatus::Verification, $this->admin);
    app(ComputeResultsAction::class)->execute($exam);
    app(PublishResultsAction::class)->execute($exam, $this->admin);

    $res2Before = Result::query()->where('exam_id', $exam->id)->where('student_id', $this->student2->id)->firstOrFail();
    expect($res2Before->result_status)->toBe(ResultStatus::Atkt)->and($res2Before->backlog_count)->toBe(1);

    // Supplementary exam: only failed subject s1 allowed, only failed student2 on roster
    $supp = app(ExamService::class)->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'BCA Sem 1 Supplementary',
        'type' => ExamType::Supplementary->value,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-10',
    ], $this->admin);

    // s2 had no failures → rejected
    expect(fn () => app(ExamScheduleService::class)->save($supp, null, ['subject_id' => $this->s2->id, 'date' => '2026-12-02', 'start_time' => '10:00', 'end_time' => '13:00']))
        ->toThrow(ExamException::class, 'no pending failures');

    app(ExamScheduleService::class)->save($supp, null, ['subject_id' => $this->s1->id, 'date' => '2026-12-02', 'start_time' => '10:00', 'end_time' => '13:00']);
    app(ExamService::class)->transition($supp, ExamStatus::Scheduled, $this->admin);
    app(ExamService::class)->transition($supp, ExamStatus::MarksEntry, $this->admin);

    $suppSheet = MarkSheet::query()->where('exam_id', $supp->id)->sole();
    expect($marks->roster($suppSheet)->pluck('id')->all())->toBe([$this->student2->id]);

    // Clear s1 in supplementary → merged result has both s1 (attempt 2) and s2 (copied)
    $marks->saveRow($suppSheet, $this->student2->id, '20', '40', false, $this->facultyA);
    $marks->submit($suppSheet, $this->facultyA);
    $marks->verify($suppSheet, $this->hod);
    app(ExamService::class)->transition($supp, ExamStatus::Verification, $this->admin);
    app(ComputeResultsAction::class)->execute($supp);
    app(PublishResultsAction::class)->execute($supp, $this->admin);

    $res2After = Result::query()->with('subjects')->where('exam_id', $supp->id)->where('student_id', $this->student2->id)->firstOrFail();
    $s1Row = $res2After->subjects->firstWhere('subject_id', $this->s1->id);

    expect($res2After->result_status)->toBe(ResultStatus::Pass)
        ->and($res2After->backlog_count)->toBe(0)
        ->and($res2After->subjects->count())->toBe(2)
        ->and($s1Row->attempt_no)->toBe(2)
        ->and($s1Row->is_pass)->toBeTrue();
});

it('allows internal marks entry for Internal exams without producing SGPA results', function (): void {
    $internalExam = app(ExamService::class)->save(null, [
        'academic_year_id' => $this->setup->year->id,
        'semester_id' => $this->setup->semester->id,
        'name' => 'Mid-Sem Internal',
        'type' => ExamType::Internal->value,
        'start_date' => '2026-10-10',
        'end_date' => '2026-10-15',
    ], $this->admin);

    $schedule = app(ExamScheduleService::class)->save($internalExam, null, [
        'subject_id' => $this->s1->id,
        'date' => '2026-10-12',
        'start_time' => '10:00',
        'end_time' => '11:30',
    ]);
    expect($schedule->max_marks)->toBe(30);

    app(ExamService::class)->transition($internalExam, ExamStatus::Scheduled, $this->admin);
    app(ExamService::class)->transition($internalExam, ExamStatus::MarksEntry, $this->admin);

    $sheet = MarkSheet::query()->where('exam_id', $internalExam->id)->sole();
    $marks = app(MarksService::class);

    expect(fn () => $marks->saveRow($sheet, $this->student1->id, '25', '10', false, $this->facultyA))
        ->toThrow(MarksException::class, 'do not accept external marks');

    $marks->saveRow($sheet, $this->student1->id, '25', null, false, $this->facultyA);
    $marks->saveRow($sheet, $this->student2->id, '22', null, false, $this->facultyA);
    $marks->submit($sheet, $this->facultyA);
    $marks->verify($sheet, $this->hod);

    app(ExamService::class)->transition($internalExam, ExamStatus::Verification, $this->admin);

    expect(fn () => app(ComputeResultsAction::class)->execute($internalExam))
        ->toThrow(ExamException::class, 'External and Supplementary');
});

it('renders marks entry, import and HOD verification Livewire pages cleanly', function (): void {
    $exam = createExternalExamInMarksEntry($this);
    $sheet1 = MarkSheet::query()->where('exam_id', $exam->id)->where('subject_id', $this->s1->id)->firstOrFail();

    $this->actingAs($this->facultyA)->get(route('marks.index'))->assertOk()->assertSee('BCA-101');
    $this->actingAs($this->facultyA)->get(route('marks.import', $sheet1))->assertOk()->assertSee('enrollment_no');

    Livewire::actingAs($this->facultyA)->test(MarkSheetEditor::class, ['sheet' => $sheet1])
        ->set('rows.'.$this->student1->id.'.internal', '25')
        ->set('rows.'.$this->student1->id.'.external', '55')
        ->set('rows.'.$this->student2->id.'.is_absent', true)
        ->call('submitSheet')
        ->assertDispatched('toast', type: 'success');

    $this->flushSession();
    $this->actingAs($this->hod)->get(route('marks.verify'))->assertOk()->assertSee('BCA-101');

    Livewire::actingAs($this->hod)->test(MarkSheetEditor::class, ['sheet' => $sheet1])
        ->call('verifySheet')
        ->assertDispatched('toast', type: 'success');

    expect($sheet1->fresh()->status)->toBe(MarkStatus::Verified);
});
