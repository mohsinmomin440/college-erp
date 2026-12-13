<?php

declare(strict_types=1);

use App\Actions\Fees\GenerateInvoicesAction;
use App\Actions\Fees\RecordPaymentAction;
use App\Enums\AttendanceStatus;
use App\Enums\AudienceType;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\PaymentMode;
use App\Enums\ResultStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\Weekday;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\CgpaSnapshot;
use App\Models\Division;
use App\Models\Exam;
use App\Models\Guardian;
use App\Models\Notice;
use App\Models\Period;
use App\Models\Result;
use App\Models\ResultSubject;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Attendance\AttendanceService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

beforeEach(fn () => seedRoles());

function asToken(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

function assertJsonHasNoFloats(mixed $value, string $path = 'root'): void
{
    if (is_float($value)) {
        test()->fail("Unexpected float [{$value}] at JSON path {$path}.");
    }

    if (is_array($value)) {
        foreach ($value as $k => $v) {
            assertJsonHasNoFloats($v, $path.'.'.$k);
        }
    }
}

it('enforces the IDOR matrix across student, parent, and faculty tokens', function () {
    $setup = feeSetup(students: 2);
    /** @var Student $studentA */
    $studentA = $setup->students[0];
    /** @var Student $studentB */
    $studentB = $setup->students[1];

    $paymentB = app(RecordPaymentAction::class)->counter(
        app(GenerateInvoicesAction::class)->forStudent($studentB, $setup->structure),
        Money::fromRupees(5000),
        PaymentMode::Cash,
        null,
        'ref-idor-b',
        $setup->accountant,
    );
    $receiptB = $paymentB->receipt()->firstOrFail();

    $exam = Exam::factory()->create([
        'academic_year_id' => $setup->year->id,
        'semester_id' => $setup->semester->id,
        'status' => ExamStatus::Published,
    ]);
    $resultB = Result::factory()->create([
        'student_id' => $studentB->id,
        'exam_id' => $exam->id,
        'semester_id' => $setup->semester->id,
        'published_at' => now(),
        'result_status' => ResultStatus::Pass,
    ]);

    $parentAUser = userWithRole(RoleName::Parent);
    $guardianA = Guardian::factory()->create(['user_id' => $parentAUser->id]);
    $guardianA->students()->attach($studentA->id, ['is_primary' => true]);

    $facultyUser = facultyIn($setup->department);

    $tokenA = $studentA->user->createToken('stu-a', ['student:read'])->plainTextToken;
    $parentTokenA = $parentAUser->createToken('par-a', ['parent:read'])->plainTextToken;
    $facultyToken = $facultyUser->createToken('fac', ['faculty:read', 'faculty:attendance'])->plainTextToken;

    // Student A -> Student B endpoints -> 404
    foreach ([
        "/api/v1/students/{$studentB->id}/attendance",
        "/api/v1/students/{$studentB->id}/fees",
        "/api/v1/students/{$studentB->id}/receipts",
        "/api/v1/students/{$studentB->id}/results",
        "/api/v1/students/{$studentB->id}/timetable",
        "/api/v1/receipts/{$receiptB->id}",
        "/api/v1/results/{$resultB->id}",
    ] as $url) {
        asToken($tokenA)->getJson($url)->assertNotFound();
    }

    // Parent A -> other family's child B -> 404
    foreach ([
        "/api/v1/students/{$studentB->id}/attendance",
        "/api/v1/students/{$studentB->id}/fees",
        "/api/v1/students/{$studentB->id}/receipts",
        "/api/v1/students/{$studentB->id}/results",
        "/api/v1/students/{$studentB->id}/timetable",
        "/api/v1/receipts/{$receiptB->id}",
        "/api/v1/results/{$resultB->id}",
    ] as $url) {
        asToken($parentTokenA)->getJson($url)->assertNotFound();
    }

    // Parent A -> own child A -> 200
    foreach ([
        "/api/v1/students/{$studentA->id}/attendance",
        "/api/v1/students/{$studentA->id}/fees",
        "/api/v1/students/{$studentA->id}/receipts",
        "/api/v1/students/{$studentA->id}/results",
        "/api/v1/students/{$studentA->id}/timetable",
    ] as $url) {
        asToken($parentTokenA)->getJson($url)->assertOk();
    }

    // Faculty token -> student endpoints -> 404
    foreach ([
        "/api/v1/students/{$studentA->id}/attendance",
        "/api/v1/students/{$studentA->id}/fees",
        "/api/v1/students/{$studentA->id}/receipts",
        "/api/v1/students/{$studentA->id}/results",
        "/api/v1/students/{$studentA->id}/timetable",
        "/api/v1/receipts/{$receiptB->id}",
        "/api/v1/results/{$resultB->id}",
    ] as $url) {
        asToken($facultyToken)->getJson($url)->assertNotFound();
    }
});

it('returns attendance matching AttendanceReportService and scopes by enrolled academic year', function () {
    $setup = attendanceSetup(students: 2);
    /** @var Student $student */
    $student = $setup->students[0];
    $token = $student->user->createToken('stu', ['student:read'])->plainTextToken;

    // 0 sessions -> percent is null
    $this->withToken($token)
        ->getJson("/api/v1/students/{$student->id}/attendance")
        ->assertOk()
        ->assertJsonPath('data.overall.held', 0)
        ->assertJsonPath('data.overall.percent', null);

    $service = app(AttendanceService::class);
    $session = $service->open($setup->allocation, today(), $setup->period, $setup->teacher->faculty, $setup->entry);
    $service->submit($session, [
        $setup->students[0]->id => AttendanceStatus::Present->value,
        $setup->students[1]->id => AttendanceStatus::Absent->value,
    ], $setup->teacher);

    // Extra historical session from a prior year the student was ALSO enrolled in
    $oldYear = AcademicYear::factory()->startingIn(2025)->create();
    $oldDiv = Division::factory()->create([
        'course_id' => $setup->course->id,
        'semester_id' => $setup->semester->id,
        'academic_year_id' => $oldYear->id,
        'name' => 'A',
    ]);
    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'academic_year_id' => $oldYear->id,
        'semester_id' => $setup->semester->id,
        'division_id' => $oldDiv->id,
        'status' => EnrollmentStatus::Promoted,
    ]);
    $oldAllocation = SubjectAllocation::factory()->create([
        'academic_year_id' => $oldYear->id,
        'division_id' => $oldDiv->id,
        'faculty_id' => $setup->teacher->faculty->id,
        'subject_id' => $setup->allocation->subject_id,
    ]);
    $oldSession = AttendanceSession::factory()->create([
        'subject_allocation_id' => $oldAllocation->id,
        'division_id' => $oldDiv->id,
        'period_id' => $setup->period->id,
        'marked_by' => $setup->teacher->faculty->id,
        'date' => '2025-09-10',
        'submitted_at' => now(),
    ]);
    AttendanceRecord::query()->create([
        'session_id' => $oldSession->id,
        'student_id' => $student->id,
        'status' => AttendanceStatus::Absent,
    ]);

    $expectedCurrent = app(AttendanceReportService::class)->forStudent($student, academicYearId: $setup->year->id);
    $apiRes = $this->withToken($token)
        ->getJson("/api/v1/students/{$student->id}/attendance")
        ->assertOk();

    expect((float) $apiRes->json('data.overall.percent'))->toBe((float) $expectedCurrent['overall']['percent'])
        ->and($apiRes->json('data.overall.held'))->toBe(1)
        ->and($apiRes->json('data.subjects.0.subject.code'))->toBe('CS101')
        ->and($apiRes->json('data.subjects.0.band'))->toBe($expectedCurrent['subjects'][0]['band']);

    // Querying enrolled prior year works
    $this->withToken($token)
        ->getJson("/api/v1/students/{$student->id}/attendance?academic_year_id={$oldYear->id}")
        ->assertOk()
        ->assertJsonPath('data.overall.held', 1)
        ->assertJsonPath('data.overall.attended', 0);

    // Querying an academic year the student was never enrolled in -> 422
    $otherYear = AcademicYear::factory()->startingIn(2024)->create();
    $this->withToken($token)
        ->getJson("/api/v1/students/{$student->id}/attendance?academic_year_id={$otherYear->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('academic_year_id');
});

it('returns fees with recalculated fines, integer paise only, and signed receipt verify URLs', function () {
    $setup = feeSetup(students: 1);
    $student = $setup->student;
    $token = $student->user->createToken('stu', ['student:read'])->plainTextToken;

    // Move past first due date (2026-07-01 + 3 grace days = 2026-07-04) to trigger overdue fine
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));

    $feesRes = $this->withToken($token)
        ->getJson("/api/v1/students/{$student->id}/fees")
        ->assertOk();

    assertJsonHasNoFloats($feesRes->json());

    $freshInvoice = $setup->invoice->fresh(['installments']);
    expect($feesRes->json('data.totals.outstanding.amount_paise'))->toBe($freshInvoice->outstanding()->paise)
        ->and($feesRes->json('data.totals.fine_due.amount_paise'))->toBe($freshInvoice->fineDue()->paise)
        ->and($feesRes->json('data.invoices.0.status.value'))->toBe('overdue')
        ->and($feesRes->json('data.invoices.0.status.label'))->toBe('Overdue');

    $payment = app(RecordPaymentAction::class)->counter(
        $freshInvoice,
        Money::fromRupees(5000),
        PaymentMode::Cash,
        null,
        'ref-receipt-1',
        $setup->accountant,
    );
    $receipt = $payment->receipt()->firstOrFail();

    $listRes = $this->withToken($token)
        ->getJson("/api/v1/students/{$student->id}/receipts")
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
    assertJsonHasNoFloats($listRes->json());

    $showRes = $this->withToken($token)
        ->getJson("/api/v1/receipts/{$receipt->id}")
        ->assertOk()
        ->assertJsonPath('data.receipt_no', $receipt->receipt_no)
        ->assertJsonPath('data.amount.amount_paise', 500000);
    assertJsonHasNoFloats($showRes->json());
    expect($showRes->json('data.issued_at'))->toMatch('/\+05:30$/');

    // Signed verify URL resolves cleanly on web
    $verifyUrl = $showRes->json('data.verify_url');
    $this->get($verifyUrl)->assertOk()->assertSee($receipt->receipt_no);
});

it('hides unpublished and withheld results with 404 and allows dropped/tc_issued read-only access when active', function () {
    $setup = feeSetup(students: 1);
    $student = $setup->student;
    $subject = Subject::factory()->create(['course_id' => $setup->course->id, 'semester_id' => $setup->semester->id, 'code' => 'BCA101']);

    $examPub = Exam::factory()->create(['academic_year_id' => $setup->year->id, 'semester_id' => $setup->semester->id, 'status' => ExamStatus::Published]);
    $examDraft = Exam::factory()->create(['academic_year_id' => $setup->year->id, 'semester_id' => $setup->semester->id, 'status' => ExamStatus::Verification]);

    $published = Result::factory()->create([
        'student_id' => $student->id,
        'exam_id' => $examPub->id,
        'semester_id' => $setup->semester->id,
        'published_at' => now(),
        'result_status' => ResultStatus::Pass,
        'sgpa' => '8.75',
    ]);
    ResultSubject::factory()->create(['result_id' => $published->id, 'subject_id' => $subject->id]);
    CgpaSnapshot::query()->create([
        'student_id' => $student->id,
        'semester_id' => $setup->semester->id,
        'exam_id' => $examPub->id,
        'cgpa' => '8.75',
        'total_credits' => 4,
        'earned_credits' => 4,
    ]);

    $unpublished = Result::factory()->create([
        'student_id' => $student->id,
        'exam_id' => $examDraft->id,
        'semester_id' => $setup->semester->id,
        'published_at' => null,
    ]);

    $examWithheld = Exam::factory()->create(['academic_year_id' => $setup->year->id, 'semester_id' => $setup->semester->id, 'status' => ExamStatus::Published]);
    $withheld = Result::factory()->create([
        'student_id' => $student->id,
        'exam_id' => $examWithheld->id,
        'semester_id' => $setup->semester->id,
        'published_at' => now(),
        'result_status' => ResultStatus::Withheld,
        'withheld_reason' => 'Pending docs',
    ]);

    $token = $student->user->createToken('stu', ['student:read'])->plainTextToken;

    $listRes = $this->withToken($token)
        ->getJson("/api/v1/students/{$student->id}/results")
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $published->id)
        ->assertJsonPath('data.0.cgpa', '8.75');
    assertJsonHasNoFloats($listRes->json());

    $detailRes = $this->withToken($token)
        ->getJson("/api/v1/results/{$published->id}")
        ->assertOk()
        ->assertJsonPath('data.subjects.0.subject.code', 'BCA101')
        ->assertJsonPath('data.status.value', 'pass');
    assertJsonHasNoFloats($detailRes->json());

    $this->withToken($token)->getJson("/api/v1/results/{$unpublished->id}")->assertNotFound();
    $this->withToken($token)->getJson("/api/v1/results/{$withheld->id}")->assertNotFound();

    // TC issued (during grace window before user deactivation) and dropped parent-readable student still read results/fees
    $student->forceFill(['status' => StudentStatus::TcIssued])->save();
    $this->withToken($token)->getJson("/api/v1/results/{$published->id}")->assertOk();
    $this->withToken($token)->getJson("/api/v1/students/{$student->id}/fees")->assertOk();

    $student->forceFill(['status' => StudentStatus::Dropped])->save();
    $parentUser = userWithRole(RoleName::Parent);
    Guardian::factory()->create(['user_id' => $parentUser->id])->students()->attach($student->id, ['is_primary' => true]);
    $parToken = $parentUser->createToken('par', ['parent:read'])->plainTextToken;
    asToken($parToken)->getJson("/api/v1/students/{$student->id}/results")->assertOk();
    asToken($parToken)->getJson("/api/v1/students/{$student->id}/fees")->assertOk();
});

it('returns batch-filtered timetable and pinned visible notices marking single notice read', function () {
    $setup = attendanceSetup(students: 1);
    $student = $setup->students[0];
    $batchA = Batch::factory()->create(['division_id' => $setup->division->id, 'name' => 'B1']);
    $batchB = Batch::factory()->create(['division_id' => $setup->division->id, 'name' => 'B2']);
    $student->batches()->attach($batchA->id);

    $period2 = Period::factory()->create(['name' => 'P2', 'start_time' => '10:00', 'end_time' => '11:00']);
    $faculty2 = facultyIn($setup->department);
    $sub2 = Subject::factory()->create(['course_id' => $setup->course->id, 'semester_id' => $setup->semester->id, 'code' => 'CS102']);
    $allocB1 = SubjectAllocation::factory()->create(['division_id' => $setup->division->id, 'batch_id' => $batchA->id, 'faculty_id' => $faculty2->faculty->id, 'subject_id' => $sub2->id]);
    $allocB2 = SubjectAllocation::factory()->create(['division_id' => $setup->division->id, 'batch_id' => $batchB->id, 'faculty_id' => $setup->teacher->faculty->id, 'subject_id' => $sub2->id]);

    TimetableEntry::factory()->create(['subject_allocation_id' => $allocB1->id, 'period_id' => $period2->id, 'day_of_week' => Weekday::Wednesday]);
    TimetableEntry::factory()->create(['subject_allocation_id' => $allocB2->id, 'period_id' => $period2->id, 'day_of_week' => Weekday::Thursday]);

    $token = $student->user->createToken('stu', ['student:read'])->plainTextToken;

    $ttRes = $this->withToken($token)->getJson("/api/v1/students/{$student->id}/timetable")->assertOk();
    $codes = collect($ttRes->json('data.entries'))->pluck('subject.code')->all();
    expect($codes)->toContain('CS101', 'CS102')
        ->and($ttRes->json('data.entries'))->toHaveCount(2);

    // Notices: pinned first, scheduled/other-role hidden (404), show marks read
    $admin = userWithRole(RoleName::Admin);
    $regular = Notice::factory()->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id, 'publish_at' => now()->subMinute()]);
    $pinned = Notice::factory()->pinned()->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id, 'publish_at' => now()->subHour()]);
    $facultyOnly = Notice::factory()->create(['audience_type' => AudienceType::Role, 'audience_ids' => ['faculty'], 'created_by' => $admin->id]);
    $scheduled = Notice::factory()->scheduled()->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id]);

    $noticesRes = $this->withToken($token)->getJson('/api/v1/notices')->assertOk();
    expect($noticesRes->json('meta.total'))->toBe(2)
        ->and($noticesRes->json('data.0.id'))->toBe($pinned->id)
        ->and($noticesRes->json('data.1.id'))->toBe($regular->id);

    $this->withToken($token)->getJson("/api/v1/notices/{$facultyOnly->id}")->assertNotFound();
    $this->withToken($token)->getJson("/api/v1/notices/{$scheduled->id}")->assertNotFound();

    $this->withToken($token)->getJson("/api/v1/notices/{$regular->id}")
        ->assertOk()
        ->assertJsonPath('data.is_read', true);

    $this->assertDatabaseHas('notice_reads', ['notice_id' => $regular->id, 'user_id' => $student->user_id]);
});

it('keeps query count bounded across paginated list endpoints', function () {
    $setup = feeSetup(students: 1);
    $student = $setup->student;
    $admin = userWithRole(RoleName::Admin);
    $token = $student->user->createToken('stu', ['student:read'])->plainTextToken;

    $recordPayment = app(RecordPaymentAction::class);

    // Seed 2 items first
    Notice::factory()->count(2)->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id]);
    foreach (range(1, 2) as $i) {
        $recordPayment->counter($setup->invoice->fresh(), Money::fromRupees(100), PaymentMode::Cash, null, 'q-r-'.$i, $setup->accountant);
        $exam = Exam::factory()->create(['academic_year_id' => $setup->year->id, 'semester_id' => $setup->semester->id, 'status' => ExamStatus::Published]);
        Result::factory()->create(['student_id' => $student->id, 'exam_id' => $exam->id, 'semester_id' => $setup->semester->id, 'published_at' => now()]);
    }

    $countQueries = function (string $uri) use ($token): int {
        // Warm permission/settings caches first so small vs large compares query growth only.
        asToken($token)->getJson($uri)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        asToken($token)->getJson($uri)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $qNoticesSmall = $countQueries('/api/v1/notices');
    $qReceiptsSmall = $countQueries("/api/v1/students/{$student->id}/receipts");
    $qResultsSmall = $countQueries("/api/v1/students/{$student->id}/results");

    // Seed 13 more (total 15)
    Notice::factory()->count(13)->create(['audience_type' => AudienceType::All, 'audience_ids' => [], 'created_by' => $admin->id]);
    foreach (range(3, 15) as $i) {
        $recordPayment->counter($setup->invoice->fresh(), Money::fromRupees(100), PaymentMode::Cash, null, 'q-r-'.$i, $setup->accountant);
        $exam = Exam::factory()->create(['academic_year_id' => $setup->year->id, 'semester_id' => $setup->semester->id, 'status' => ExamStatus::Published]);
        Result::factory()->create(['student_id' => $student->id, 'exam_id' => $exam->id, 'semester_id' => $setup->semester->id, 'published_at' => now()]);
    }

    $qNoticesLarge = $countQueries('/api/v1/notices');
    $qReceiptsLarge = $countQueries("/api/v1/students/{$student->id}/receipts");
    $qResultsLarge = $countQueries("/api/v1/students/{$student->id}/results");

    expect($qNoticesLarge)->toBe($qNoticesSmall)
        ->and($qReceiptsLarge)->toBe($qReceiptsSmall)
        ->and($qResultsLarge)->toBe($qResultsSmall);
});
