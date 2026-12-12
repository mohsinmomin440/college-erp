<?php

declare(strict_types=1);

use App\Actions\Fees\RecordPaymentAction;
use App\Enums\AdmissionStatus;
use App\Enums\ApprovalStatus;
use App\Enums\AttendanceStatus;
use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\FeeStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\MarkStatus;
use App\Enums\PaymentMode;
use App\Enums\ResultStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Enums\Weekday;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\CertificateRequest;
use App\Models\CgpaSnapshot;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Exam;
use App\Models\Faculty;
use App\Models\FeeInstallment;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\LeaveRequest;
use App\Models\MarkSheet;
use App\Models\Period;
use App\Models\Refund;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFee;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Models\Upload;
use App\Models\User;
use App\Services\Dashboard\AccountantDashboardService;
use App\Services\Dashboard\AdminDashboardService;
use App\Services\Dashboard\FacultyDashboardService;
use App\Services\Dashboard\HodDashboardService;
use App\Services\Dashboard\StudentDashboardService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    seedRoles();
    Cache::flush();
});

it('renders empty state gracefully on all 6 role dashboards when DB has no academic records', function () {
    $admin = userWithRole(RoleName::Admin);
    $hod = hodOf(Department::factory()->create());
    $faculty = facultyIn();
    $accountant = userWithRole(RoleName::Accountant);
    $studentUser = userWithRole(RoleName::Student);
    $parentUser = userWithRole(RoleName::Parent);

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Admin dashboard');
    $this->actingAs($hod)->get(route('hod.dashboard'))->assertOk()->assertSee('HOD dashboard');
    $this->actingAs($faculty)->get(route('faculty.dashboard'))->assertOk()->assertSee('Faculty dashboard');
    $this->actingAs($accountant)->get(route('accountant.dashboard'))->assertOk()->assertSee('Accountant dashboard');
    $this->actingAs($studentUser)->get(route('student.dashboard'))->assertOk()->assertSee('No active student profile');
    $this->actingAs($parentUser)->get(route('parent.dashboard'))->assertOk()->assertSee('No linked children found');
});

it('matches raw SQL for Admin, HOD, Accountant, Faculty, Student, and Parent dashboards, hides unpublished results, caches aggregates, and validates chart JSON', function () {
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $csDept = Department::factory()->create(['code' => 'CS']);
    $comDept = Department::factory()->create(['code' => 'COM']);

    $bca = Course::factory()->withSemesters()->create(['department_id' => $csDept->id, 'code' => 'BCA']);
    $bcom = Course::factory()->withSemesters()->create(['department_id' => $comDept->id, 'code' => 'BCOM']);
    $bcaSem1 = $bca->semesters()->where('number', 1)->firstOrFail();
    $bcomSem1 = $bcom->semesters()->where('number', 1)->firstOrFail();

    $divCs = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $bcaSem1->id, 'academic_year_id' => $year->id, 'name' => 'A']);
    $divCom = Division::factory()->create(['course_id' => $bcom->id, 'semester_id' => $bcomSem1->id, 'academic_year_id' => $year->id, 'name' => 'A']);

    $admin = userWithRole(RoleName::Admin);
    $accountant = userWithRole(RoleName::Accountant);
    $hodCs = hodOf($csDept);
    $facultyUser = facultyIn($csDept, ['name' => 'Prof Active']);
    $inactiveFacultyUser = User::factory()->role(RoleName::Faculty)->create(['status' => UserStatus::Inactive]);
    Faculty::factory()->create(['user_id' => $inactiveFacultyUser->id, 'department_id' => $comDept->id]);

    $makeStudent = function (Division $div, StudentStatus $status = StudentStatus::Active): Student {
        $st = Student::factory()->create([
            'course_id' => $div->course_id,
            'current_semester_id' => $div->semester_id,
            'division_id' => $div->id,
            'academic_year_id' => $div->academic_year_id,
            'status' => $status,
        ]);
        StudentEnrollment::query()->create([
            'student_id' => $st->id,
            'academic_year_id' => $div->academic_year_id,
            'semester_id' => $div->semester_id,
            'division_id' => $div->id,
            'status' => $status === StudentStatus::Detained ? EnrollmentStatus::Detained : EnrollmentStatus::Active,
            'enrolled_at' => '2026-06-15',
        ]);

        return $st;
    };

    $stCs1 = $makeStudent($divCs, StudentStatus::Active);
    $stCs2 = $makeStudent($divCs, StudentStatus::Detained);
    $stCom = $makeStudent($divCom, StudentStatus::Active);
    $droppedStudent = $makeStudent($divCs, StudentStatus::Dropped);
    $passedOutStudent = $makeStudent($divCs, StudentStatus::PassedOut);
    unset($droppedStudent, $passedOutStudent);

    // Subject + Period + Today's Timetable + Submitted Attendance (stCs1 absent 1/2 -> 50% < 75%)
    $subject = Subject::factory()->create(['course_id' => $bca->id, 'semester_id' => $bcaSem1->id, 'code' => 'CS101']);
    $alloc = SubjectAllocation::factory()->create(['academic_year_id' => $year->id, 'subject_id' => $subject->id, 'division_id' => $divCs->id, 'faculty_id' => $facultyUser->faculty->id]);
    $period = Period::factory()->create(['name' => 'P1', 'start_time' => '09:00', 'end_time' => '10:00']);

    if ($weekday = Weekday::fromDate(today())) {
        TimetableEntry::factory()->create([
            'division_id' => $divCs->id,
            'subject_allocation_id' => $alloc->id,
            'faculty_id' => $facultyUser->faculty->id,
            'period_id' => $period->id,
            'day_of_week' => $weekday,
        ]);
    }

    $sess1 = AttendanceSession::query()->create(['subject_allocation_id' => $alloc->id, 'division_id' => $divCs->id, 'period_id' => $period->id, 'date' => today()->subDays(2)->toDateString(), 'marked_by' => $facultyUser->faculty->id]);
    $sess1->forceFill(['submitted_at' => now()])->save();
    AttendanceRecord::query()->create(['session_id' => $sess1->id, 'student_id' => $stCs1->id, 'status' => AttendanceStatus::Absent]);
    AttendanceRecord::query()->create(['session_id' => $sess1->id, 'student_id' => $stCs2->id, 'status' => AttendanceStatus::Present]);

    $sess2 = AttendanceSession::query()->create(['subject_allocation_id' => $alloc->id, 'division_id' => $divCs->id, 'period_id' => $period->id, 'date' => today()->subDay()->toDateString(), 'marked_by' => $facultyUser->faculty->id]);
    $sess2->forceFill(['submitted_at' => now()])->save();
    AttendanceRecord::query()->create(['session_id' => $sess2->id, 'student_id' => $stCs1->id, 'status' => AttendanceStatus::Present]);
    AttendanceRecord::query()->create(['session_id' => $sess2->id, 'student_id' => $stCs2->id, 'status' => AttendanceStatus::Present]);

    // Fee billing + 1 captured payment + 1 overdue invoice for stCs1
    $structure = FeeStructure::factory()->create(['academic_year_id' => $year->id, 'course_id' => $bca->id]);
    $inv1 = StudentFee::factory()->create([
        'student_id' => $stCs1->id,
        'academic_year_id' => $year->id,
        'fee_structure_id' => $structure->id,
        'gross_paise' => 1000000,
        'net_paise' => 1000000,
        'paid_paise' => 0,
        'status' => FeeStatus::Overdue,
    ]);
    $inst1 = FeeInstallment::query()->create(['student_fee_id' => $inv1->id, 'sequence' => 1, 'due_date' => today()->subDays(10)->toDateString(), 'amount_paise' => 500000, 'status' => FeeStatus::Overdue]);
    FeeInstallment::query()->create(['student_fee_id' => $inv1->id, 'sequence' => 2, 'due_date' => today()->addDays(20)->toDateString(), 'amount_paise' => 500000, 'status' => FeeStatus::Pending]);
    $payment = app(RecordPaymentAction::class)->counter($inv1, $inst1->amount_paise, PaymentMode::Cash, null, 'CASH-D1', $accountant);

    // Pending approvals across Admissions, Leaves, Certificates, Refunds
    Admission::factory()->create(['academic_year_id' => $year->id, 'course_id' => $bca->id, 'status' => AdmissionStatus::Submitted]);
    LeaveRequest::query()->create(['student_id' => $stCs1->id, 'from_date' => today()->addDay(), 'to_date' => today()->addDays(2), 'type' => LeaveType::Medical, 'reason' => 'Fever', 'status' => LeaveStatus::Pending]);
    CertificateRequest::query()->create(['student_id' => $stCs1->id, 'type' => CertificateType::Bonafide, 'status' => CertificateStatus::Requested, 'purpose' => 'Bank']);
    Refund::query()->create(['payment_id' => $payment->id, 'amount_paise' => 100000, 'reason' => 'Excess', 'status' => ApprovalStatus::Requested, 'requested_by' => $accountant->id]);

    // Assignments: 1 open unsubmitted for stCs1 + 1 ungraded submission for stCs2
    $asg = Assignment::factory()->create(['subject_allocation_id' => $alloc->id, 'due_at' => now()->addDays(2), 'created_by' => $facultyUser->id]);
    $up = Upload::query()->create(['disk' => 'local', 'path' => 'assignments/'.$asg->id.'/x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size' => 100, 'uploaded_by' => $stCs2->user_id]);
    AssignmentSubmission::query()->create(['assignment_id' => $asg->id, 'student_id' => $stCs2->id, 'upload_id' => $up->id, 'submitted_at' => now(), 'is_late' => false]);

    // Results: 1 published (8.40 SGPA) + 1 unpublished draft (9.90 SGPA MUST STAY HIDDEN!)
    $pubExam = Exam::factory()->create(['academic_year_id' => $year->id, 'semester_id' => $bcaSem1->id, 'type' => ExamType::External, 'status' => ExamStatus::Published]);
    Result::factory()->create(['student_id' => $stCs1->id, 'exam_id' => $pubExam->id, 'semester_id' => $bcaSem1->id, 'sgpa' => '8.40', 'result_status' => ResultStatus::Pass, 'published_at' => now()->subDay()]);
    CgpaSnapshot::query()->create(['student_id' => $stCs1->id, 'semester_id' => $bcaSem1->id, 'exam_id' => $pubExam->id, 'cgpa' => '8.40', 'total_credits' => 20, 'earned_credits' => 20]);

    $draftExam = Exam::factory()->create(['academic_year_id' => $year->id, 'semester_id' => $bcaSem1->id, 'type' => ExamType::Supplementary, 'status' => ExamStatus::Verification]);
    Result::factory()->create(['student_id' => $stCs1->id, 'exam_id' => $draftExam->id, 'semester_id' => $bcaSem1->id, 'sgpa' => '9.90', 'result_status' => ResultStatus::Pass, 'published_at' => null]);

    // MarkSheet draft for Faculty
    MarkSheet::factory()->create(['exam_id' => $draftExam->id, 'subject_id' => $subject->id, 'division_id' => $divCs->id, 'status' => MarkStatus::Submitted]);

    // --- 1. Admin Dashboard vs raw SQL + Cache hit check ---
    $rawStudents = (int) DB::table('students')->whereNull('deleted_at')->whereIn('status', ['active', 'detained'])->count();
    $rawFaculty = (int) DB::table('faculties as f')->join('users as u', 'u.id', '=', 'f.user_id')->whereNull('f.deleted_at')->whereNull('u.deleted_at')->where('u.status', 'active')->count();
    $rawFeeRow = DB::table('student_fees')->where('academic_year_id', $year->id)->where('status', '!=', 'cancelled')
        ->selectRaw('COALESCE(SUM(net_paise), 0) as net_total, COALESCE(SUM(paid_paise), 0) as paid_total')->first();
    $expectedCollectionRate = round(((int) $rawFeeRow->paid_total / (int) $rawFeeRow->net_total) * 100, 1);

    $adminSvc = app(AdminDashboardService::class);
    $adminMetrics = $adminSvc->metrics($year->id);

    expect($adminMetrics['kpis']['activeStudents'])->toBe($rawStudents)
        ->and($rawStudents)->toBe(3) // stCs1, stCs2, stCom (excludes dropped & passed_out)
        ->and($adminMetrics['kpis']['activeFaculty'])->toBe($rawFaculty)
        ->and($rawFaculty)->toBe(2) // hodCs + facultyUser (excludes inactiveFacultyUser)
        ->and($adminMetrics['kpis']['pendingAdmissions'])->toBe(1)
        ->and($adminMetrics['kpis']['pendingLeaves'])->toBe(1)
        ->and($adminMetrics['kpis']['pendingCertificates'])->toBe(1)
        ->and($adminMetrics['kpis']['pendingRefunds'])->toBe(1)
        ->and($adminMetrics['kpis']['pendingApprovalsCount'])->toBe(4)
        ->and($adminMetrics['kpis']['feeCollectionRatePercent'])->toBe($expectedCollectionRate);

    // Cache hit test: 2nd metrics() call issues 0 SQL queries
    DB::flushQueryLog();
    DB::enableQueryLog();
    $cachedMetrics = $adminSvc->metrics($year->id);
    $cachedQueries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($cachedQueries)->toBe(0)
        ->and($cachedMetrics)->toBe($adminMetrics);

    // --- 2. HOD Dashboard scoped strictly to CS dept ---
    $hodMetrics = app(HodDashboardService::class)->metrics($hodCs, $year->id);
    expect($hodMetrics['kpis']['departmentStudents'])->toBe(2) // stCs1 + stCs2 only, NOT stCom
        ->and($hodMetrics['kpis']['departmentFaculty'])->toBe(2) // hodCs + facultyUser
        ->and($hodMetrics['kpis']['departmentAttendancePercent'])->toBe(75.0)
        ->and($hodMetrics['kpis']['pendingLeavesCount'])->toBe(1)
        ->and($hodMetrics['kpis']['pendingMarkVerificationsCount'])->toBe(1);

    // --- 3. Accountant Dashboard exact cash totals ---
    $rawDuePaise = (int) DB::table('fee_installments as fi')
        ->join('student_fees as sf', 'sf.id', '=', 'fi.student_fee_id')
        ->where('sf.academic_year_id', $year->id)
        ->where('sf.status', '!=', 'cancelled')
        ->selectRaw('COALESCE(SUM(GREATEST(0, CAST(fi.amount_paise AS SIGNED) - CAST(fi.paid_paise AS SIGNED)) + GREATEST(0, CAST(fi.fine_paise AS SIGNED) - CAST(fi.fine_paid_paise AS SIGNED))), 0) as due')
        ->value('due');

    $accMetrics = app(AccountantDashboardService::class)->metrics($year->id);
    expect($accMetrics['kpis']['collectedTodayPaise'])->toBe(500000)
        ->and($accMetrics['kpis']['totalReceivablePaise'])->toBe($rawDuePaise)
        ->and($accMetrics['kpis']['defaultersCount'])->toBe(1)
        ->and($accMetrics['kpis']['pendingRefundsCount'])->toBe(1);

    // --- 4. Faculty Dashboard real-time grading queue ---
    $facData = app(FacultyDashboardService::class)->forUser($facultyUser, $year->id);
    expect($facData['kpis']['pendingGradingCount'])->toBe(1);

    // --- 5. Student Dashboard hides unpublished 9.90 result and shows attendance alert (50% < 75%) ---
    $stuData = app(StudentDashboardService::class)->forStudent($stCs1, $stCs1->user);
    expect($stuData['kpis']['attendancePercent'])->toBe(50.0)
        ->and($stuData['kpis']['attendanceAlert'])->toBeTrue()
        ->and($stuData['kpis']['feeDuePaise'])->toBe($rawDuePaise)
        ->and($stuData['kpis']['openAssignmentsCount'])->toBe(1)
        ->and($stuData['kpis']['latestSgpa'])->toBe('8.40');

    // --- 6. HTTP renders valid Chart.js data-chart JSON & blocks Parent ?child= tampering ---
    $parentUser = userWithRole(RoleName::Parent);
    Guardian::factory()->create(['user_id' => $parentUser->id])->students()->attach([$stCs1->id, $stCs2->id]);

    $adminHtml = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent();
    preg_match_all('/data-chart="([^"]+)"/', (string) $adminHtml, $matches);
    expect(count($matches[1]))->toBeGreaterThanOrEqual(2);
    $firstChart = json_decode(htmlspecialchars_decode($matches[1][0], ENT_QUOTES), true);
    expect($firstChart)->toHaveKeys(['type', 'labels', 'datasets'])
        ->and($firstChart['labels'])->toContain('BCA', 'BCOM');

    $this->actingAs($hodCs)->get(route('hod.dashboard'))->assertOk()->assertSee('HOD dashboard');
    $this->actingAs($facultyUser)->get(route('faculty.dashboard'))->assertOk()->assertSee('Faculty dashboard');
    $this->actingAs($accountant)->get(route('accountant.dashboard'))->assertOk()->assertSee('Accountant dashboard');

    $this->actingAs($stCs1->user)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('Attendance alert')
        ->assertSee('8.40')
        ->assertDontSee('9.90');

    $this->actingAs($parentUser)->get(route('parent.dashboard'))->assertOk()->assertSee('Parent dashboard');
    $this->actingAs($parentUser)->get(route('parent.dashboard', ['child' => $stCs1->id]))->assertOk()->assertSee('Attendance alert');
    $this->actingAs($parentUser)->get(route('parent.dashboard', ['child' => $stCs2->id]))->assertOk()->assertSee('100.0%');
    $this->actingAs($parentUser)->get(route('parent.dashboard', ['child' => $stCom->id]))->assertForbidden();

    // Cross-role dashboard isolation
    $this->actingAs($accountant)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($accountant)->get(route('hod.dashboard'))->assertForbidden();
    $this->actingAs($hodCs)->get(route('accountant.dashboard'))->assertForbidden();
    $this->actingAs($stCs1->user)->get(route('parent.dashboard'))->assertForbidden();
    $this->actingAs($parentUser)->get(route('student.dashboard'))->assertForbidden();
});
