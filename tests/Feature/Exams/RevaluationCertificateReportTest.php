<?php

declare(strict_types=1);

use App\Actions\Exams\ComputeResultsAction;
use App\Actions\Exams\PublishResultsAction;
use App\Actions\Fees\GenerateInvoicesAction;
use App\Actions\Fees\RecordPaymentAction;
use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\PaymentMode;
use App\Enums\ResultStatus;
use App\Enums\RevaluationStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\CertificateException;
use App\Exceptions\Domain\ExamException;
use App\Jobs\DeactivateTcStudentsJob;
use App\Livewire\Exams\MyResults;
use App\Livewire\Exams\ResultReports;
use App\Models\CgpaSnapshot;
use App\Models\Department;
use App\Models\Exam;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\MarkRevision;
use App\Models\MarkSheet;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Notifications\CertificateIssuedNotification;
use App\Notifications\RevaluationDecidedNotification;
use App\Services\Accounts\AccountService;
use App\Services\Certificates\CertificateService;
use App\Services\Core\SettingsService;
use App\Services\Exams\ExamScheduleService;
use App\Services\Exams\ExamService;
use App\Services\Exams\MarksService;
use App\Services\Exams\ResultReportService;
use App\Services\Exams\RevaluationService;
use App\Services\Fees\FeeLedgerService;
use App\Support\VerificationToken;
use Database\Seeders\GradeScaleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    seedRoles();
    Storage::fake('local');
    $this->seed(GradeScaleSeeder::class);
    $this->travelTo(Carbon::parse('2026-11-20 10:00:00'));

    $this->setup = admissionSetup();
    $this->admin = userWithRole(RoleName::Admin);
    $this->hod = hodOf($this->setup->department);
    $this->faculty = facultyIn($this->setup->department);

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
        'credits' => 4,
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
        'faculty_id' => $this->faculty->faculty->id,
    ]);
    SubjectAllocation::factory()->create([
        'academic_year_id' => $this->setup->year->id,
        'subject_id' => $this->s2->id,
        'division_id' => $this->setup->division->id,
        'faculty_id' => $this->faculty->faculty->id,
    ]);

    $this->students = Student::factory()->count(3)->sequence(
        fn ($s) => ['enrollment_no' => '2026BCA000'.($s->index + 1)],
    )->create(['division_id' => $this->setup->division->id]);

    foreach ($this->students as $student) {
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

function publishExamWithScores(object $ctx, array $scores): Exam
{
    $exams = app(ExamService::class);
    $schedules = app(ExamScheduleService::class);
    $marks = app(MarksService::class);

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
    $exams->transition($exam, ExamStatus::MarksEntry, $ctx->admin);

    foreach ([$ctx->s1, $ctx->s2] as $subject) {
        $sheet = MarkSheet::query()->where('exam_id', $exam->id)->where('subject_id', $subject->id)->firstOrFail();

        foreach ($ctx->students as $idx => $student) {
            [$int, $ext, $abs] = $scores[$idx][$subject->code];
            $marks->saveRow($sheet, $student->id, $int, $ext, $abs, $ctx->faculty);
        }

        $marks->submit($sheet, $ctx->faculty);
        $marks->verify($sheet, $ctx->hod);
    }

    $exams->transition($exam, ExamStatus::Verification, $ctx->admin);
    app(ComputeResultsAction::class)->execute($exam);
    app(PublishResultsAction::class)->execute($exam, $ctx->admin);

    return $exam->refresh();
}

it('handles revaluation window, duplicate guard, authorization, unchanged completion, and single-student result+CGPA recompute', function (): void {
    Notification::fake();

    $exam = publishExamWithScores($this, [
        0 => ['BCA-101' => ['20', '20', false], 'BCA-102' => ['25', '50', false]], // fails s1 (ext 20 < 28)
        1 => ['BCA-101' => ['25', '55', false], 'BCA-102' => ['25', '55', false]],
        2 => ['BCA-101' => ['24', '50', false], 'BCA-102' => ['24', '50', false]],
    ]);

    [$studentA, $studentB] = $this->students->all();
    $resultA = Result::query()->where('exam_id', $exam->id)->where('student_id', $studentA->id)->firstOrFail();
    $resultB = Result::query()->where('exam_id', $exam->id)->where('student_id', $studentB->id)->firstOrFail();
    $originalBUpdatedAt = $resultB->updated_at;

    // Also create a published Sem 2 result for studentA so later semester CGPA snapshot refreshes
    $sem2 = $this->setup->course->semesters()->where('number', 2)->firstOrFail();
    $s3 = Subject::factory()->create(['course_id' => $this->setup->course->id, 'semester_id' => $sem2->id, 'code' => 'BCA-201', 'credits' => 4]);
    $sem2Exam = Exam::factory()->create(['academic_year_id' => $this->setup->year->id, 'semester_id' => $sem2->id, 'status' => ExamStatus::Published]);
    $sem2Result = Result::factory()->create([
        'student_id' => $studentA->id,
        'exam_id' => $sem2Exam->id,
        'semester_id' => $sem2->id,
        'sgpa' => '8.00',
        'result_status' => ResultStatus::Pass,
        'published_at' => now(),
    ]);
    $sem2Result->subjects()->create([
        'subject_id' => $s3->id,
        'internal' => '22.00',
        'external' => '50.00',
        'total' => '72.00',
        'max_total' => 100,
        'grade' => 'A',
        'grade_point' => '8.00',
        'credits' => 4,
        'credits_earned' => 4,
        'is_pass' => true,
        'is_absent' => false,
        'attempt_no' => 1,
    ]);
    CgpaSnapshot::query()->create(['student_id' => $studentA->id, 'semester_id' => $sem2->id, 'exam_id' => $sem2Exam->id, 'cgpa' => '6.67', 'total_credits' => 12, 'earned_credits' => 8]);

    $reval = app(RevaluationService::class);

    // Another student gets 403 on studentA's result
    Livewire::actingAs($studentB->user)->test(MyResults::class)
        ->call('startRevaluation', $resultA->id, $this->s1->id)
        ->assertForbidden();

    // Request succeeds for studentA within 15 days
    $req1 = $reval->request($resultA, $this->s1->id, 'Expected higher marks in Q3', $studentA->user);
    expect($req1->fee_payment_id)->toBeNull()->and($req1->status)->toBe(RevaluationStatus::Requested);

    // Duplicate request rejected
    expect(fn () => $reval->request($resultA, $this->s1->id, 'Second try', $studentA->user))
        ->toThrow(ExamException::class, 'already been submitted');

    // Unchanged marks completion → no revision, no result revised_at
    $reqNoChange = $reval->request($resultA, $this->s2->id, 'Verify s2 totaling', $studentA->user);
    $reval->complete($reqNoChange, '50', 'Verified script, score accurate', $this->hod);
    expect($reqNoChange->fresh()->status)->toBe(RevaluationStatus::Completed)
        ->and($reqNoChange->fresh()->remarks)->toContain('No change')
        ->and($resultA->fresh()->revised_at)->toBeNull();

    // Changed marks completion (20 → 40: total 60 → B+, pass!) updates ONLY studentA & both CGPA snapshots
    $reval->complete($req1, '40', 'Unchecked answer on page 8 graded', $this->hod);

    $updatedResultA = $resultA->fresh(['subjects']);
    $sem1Snap = CgpaSnapshot::query()->where('student_id', $studentA->id)->where('semester_id', $this->setup->semester->id)->firstOrFail();
    $sem2Snap = CgpaSnapshot::query()->where('student_id', $studentA->id)->where('semester_id', $sem2->id)->firstOrFail();

    expect($req1->fresh()->status)->toBe(RevaluationStatus::Completed)
        ->and($updatedResultA->result_status)->toBe(ResultStatus::Pass)
        ->and($updatedResultA->sgpa)->toBe('7.50') // (7*4 + 8*4)/8 = 7.50
        ->and($updatedResultA->revised_at)->not->toBeNull()
        ->and($sem1Snap->cgpa)->toBe('7.50')
        ->and($sem2Snap->cgpa)->toBe('7.67') // (28 + 32 + 32) / 12 = 7.666... → 7.67
        ->and($resultB->fresh()->updated_at->equalTo($originalBUpdatedAt))->toBeTrue()
        ->and(MarkRevision::query()->where('reason', 'like', 'Revaluation:%')->exists())->toBeTrue();

    Notification::assertSentTo($studentA->user, RevaluationDecidedNotification::class);

    // Outside 15-day window is rejected
    $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
    expect(fn () => $reval->request($resultB, $this->s1->id, 'Too late now', $studentB->user))
        ->toThrow(ExamException::class, 'window');

    // Revaluation queue page renders for HOD (completed requests visible under status filter)
    $this->actingAs($this->hod)->get(route('revaluations.index', ['status' => 'completed']))->assertOk()->assertSee('BCA-101');
});

it('enforces certificate no-dues TC check, sequential numbering, frozen PDFs, DUPLICATE reissue, and idempotent TC deactivation', function (): void {
    Notification::fake();

    $certs = app(CertificateService::class);
    [$studentA, $studentB] = $this->students->all();
    $parentUser = User::factory()->role(RoleName::Parent)->create(['status' => UserStatus::Active]);
    $guardian = Guardian::query()->create(['user_id' => $parentUser->id, 'name' => 'Parent A', 'relation' => 'father', 'phone' => '9999000011']);
    $studentA->guardians()->attach($guardian->id, ['is_primary' => true]);

    // Sequential numbering per type: BON 0001, BON 0002
    $bon1 = $certs->request($studentA, CertificateType::Bonafide, 'Passport application', $parentUser);

    // Duplicate open request for same type rejected
    expect(fn () => $certs->request($studentA, CertificateType::Bonafide, 'Duplicate', $studentA->user))
        ->toThrow(CertificateException::class, 'already exists');

    $certs->approve($bon1, $this->admin);
    $certs->issue($bon1, $this->admin);
    expect($bon1->fresh()->certificate_no)->toBe('BON/2026-27/0001')
        ->and($bon1->fresh()->pdf_upload_id)->not->toBeNull();

    // Parent requested it → both student and requesting parent notified
    Notification::assertSentTo([$studentA->user, $parentUser], CertificateIssuedNotification::class);

    $bon2 = $certs->request($studentB, CertificateType::Bonafide, 'Scholarship', $studentB->user);
    $certs->approve($bon2, $this->admin);
    $certs->issue($bon2, $this->admin);
    expect($bon2->fresh()->certificate_no)->toBe('BON/2026-27/0002');

    // Reject without remarks fails
    $chr = $certs->request($studentA, CertificateType::Character, 'Internship', $studentA->user);
    expect(fn () => $certs->reject($chr, 'no', $this->admin))->toThrow(CertificateException::class, 'remarks');
    $certs->reject($chr, 'Already issued last month', $this->admin);
    expect($chr->fresh()->status)->toBe(CertificateStatus::Rejected);

    // Reissue DUPLICATE copy keeps same certificate_no, bumps copy_no, creates new PDF
    $oldUploadId = $bon1->fresh()->pdf_upload_id;
    $certs->reissue($bon1, $this->admin);
    expect($bon1->fresh()->copy_no)->toBe(2)
        ->and($bon1->fresh()->certificate_no)->toBe('BON/2026-27/0001')
        ->and($bon1->fresh()->pdf_upload_id)->not->toBe($oldUploadId);

    // Public verification shows Duplicate copy #2; forged returns 404
    $verifyUrl = VerificationToken::url(VerificationToken::PURPOSE_CERTIFICATE, $bon1->verification_id);
    $this->get($verifyUrl)->assertOk()->assertSee('BON/2026-27/0001')->assertSee('Duplicate copy #2');
    $this->get('/verify/certificate/bad-token')->assertNotFound();

    // Download authorization: owner student/parent & Admin allowed; another student gets 403
    $this->actingAs($studentA->user)->get(route('certificates.download', $bon1))->assertOk();
    $this->flushSession();
    $this->actingAs($studentB->user)->get(route('certificates.download', $bon1))->assertForbidden();
    $this->flushSession();

    // TC no-dues check: create an unpaid invoice for studentA → TC approval refused with amount due
    $structure = FeeStructure::factory()->withPlan([250000], ['2026-07-01' => 10000])->create([
        'academic_year_id' => $this->setup->year->id,
        'course_id' => $this->setup->course->id,
    ]);
    $invoice = app(GenerateInvoicesAction::class)->forStudent($studentA, $structure);
    $tc = $certs->request($studentA, CertificateType::Tc, 'Transferring college', $studentA->user);

    expect(fn () => $certs->approve($tc, $this->admin, today()))
        ->toThrow(CertificateException::class, 'outstanding fee dues');

    // Pay the invoice + fines, then approve & issue TC → TC/2026-27/0001
    $accountant = userWithRole(RoleName::Accountant);
    $lockedInv = app(FeeLedgerService::class)->lock($invoice->id);
    app(FeeLedgerService::class)->recalculateFines($lockedInv);
    app(RecordPaymentAction::class)->counter($invoice->fresh('installments'), $lockedInv->outstanding(), PaymentMode::Cash, null, (string) Str::uuid(), $accountant);

    $certs->approve($tc, $this->admin, today());
    $certs->issue($tc, $this->admin);

    expect($tc->fresh()->certificate_no)->toBe('TC/2026-27/0001')
        ->and($studentA->fresh()->status)->toBe(StudentStatus::TcIssued)
        ->and(StudentEnrollment::query()->where('student_id', $studentA->id)->sole()->status)->toBe(EnrollmentStatus::Left);

    // DeactivateTcStudentsJob runs once on leaving_date + tc_deactivate_after_days and is idempotent
    (new DeactivateTcStudentsJob)->handle(app(AccountService::class), app(SettingsService::class));
    expect($studentA->user->fresh()->status)->toBe(UserStatus::Inactive);

    $auditCount = Activity::query()->where('subject_type', User::class)->where('subject_id', $studentA->user_id)->where('event', 'deactivated')->count();
    (new DeactivateTcStudentsJob)->handle(app(AccountService::class), app(SettingsService::class));
    expect(Activity::query()->where('subject_type', User::class)->where('subject_id', $studentA->user_id)->where('event', 'deactivated')->count())
        ->toBe($auditCount);
});

it('builds rank lists with competition ties, subject-wise analysis, provisional flags, and scoped reports', function (): void {
    // Student 0 and Student 1 tie on SGPA & % (both 8.00 / 75.00%); Student 2 has lower SGPA (7.00)
    $exam = publishExamWithScores($this, [
        0 => ['BCA-101' => ['25', '50', false], 'BCA-102' => ['25', '50', false]], // 75, 75 → A (8.00), 75%
        1 => ['BCA-101' => ['25', '50', false], 'BCA-102' => ['25', '50', false]], // 75, 75 → A (8.00), 75%
        2 => ['BCA-101' => ['20', '45', false], 'BCA-102' => ['20', '45', false]], // 65, 65 → B+ (7.00), 65%
    ]);

    $reports = app(ResultReportService::class);
    $ranks = $reports->rankList($exam);

    expect($ranks['provisional'])->toBeFalse()
        ->and(array_column($ranks['rows'], 'rank'))->toBe([1, 1, 3])
        ->and(array_column($ranks['rows'], 'enrollment_no'))->toBe(['2026BCA0001', '2026BCA0002', '2026BCA0003']);

    $analysis = $reports->subjectAnalysis($exam);
    expect($analysis['rows'][0]['appeared'])->toBe(3)
        ->and($analysis['rows'][0]['absent'])->toBe(0)
        ->and($analysis['rows'][0]['passed'])->toBe(3)
        ->and($analysis['rows'][0]['pass_percent'])->toBe('100.00')
        ->and($analysis['rows'][0]['highest'])->toBe('75.00')
        ->and($analysis['rows'][0]['grades'])->toBe(['A' => 2, 'B+' => 1]);

    // Admin & HOD can open ResultReports; HOD of another department sees no exams / gets 403 on student pages
    Livewire::actingAs($this->admin)->test(ResultReports::class)->assertOk()->assertSee('2026BCA0001');
    Livewire::actingAs($this->hod)->test(ResultReports::class)->assertOk()->assertSee('2026BCA0001');

    $otherHod = hodOf(Department::factory()->create(['code' => 'COM']));
    Livewire::actingAs($otherHod)->test(ResultReports::class)->assertOk()->assertDontSee('BCA Sem 1 External');
});
