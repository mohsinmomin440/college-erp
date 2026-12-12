<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\FeeStatus;
use App\Enums\ResultStatus;
use App\Enums\RiskLevel;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Livewire\Reports\AtRiskStudents;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Exam;
use App\Models\FeeInstallment;
use App\Models\FeeStructure;
use App\Models\Period;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFee;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Services\Reports\RiskReportService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(fn () => seedRoles());

it('evaluates risk boundaries in DB (30 vs 31 overdue, 2 assignments, published fail) and excludes dropped/tc students', function () {
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $csDept = Department::factory()->create(['code' => 'CS']);
    $comDept = Department::factory()->create(['code' => 'COM']);

    $bca = Course::factory()->withSemesters()->create(['department_id' => $csDept->id, 'code' => 'BCA']);
    $bcom = Course::factory()->withSemesters()->create(['department_id' => $comDept->id, 'code' => 'BCOM']);
    $sem1 = $bca->semesters()->where('number', 1)->firstOrFail();
    $bcomSem1 = $bcom->semesters()->where('number', 1)->firstOrFail();

    $divCs = Division::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id, 'academic_year_id' => $year->id, 'name' => 'A']);
    $divCom = Division::factory()->create(['course_id' => $bcom->id, 'semester_id' => $bcomSem1->id, 'academic_year_id' => $year->id, 'name' => 'A']);

    $faculty = facultyIn($csDept);
    $hodCs = hodOf($csDept);
    $admin = userWithRole(RoleName::Admin);

    $sub = Subject::factory()->create(['course_id' => $bca->id, 'semester_id' => $sem1->id]);
    $alloc = SubjectAllocation::factory()->create(['academic_year_id' => $year->id, 'subject_id' => $sub->id, 'division_id' => $divCs->id, 'faculty_id' => $faculty->faculty->id]);
    $period = Period::factory()->create();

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

    $highRisk = $makeStudent($divCs, StudentStatus::Active);
    $boundary30 = $makeStudent($divCs, StudentStatus::Active);
    $boundary31 = $makeStudent($divCs, StudentStatus::Detained); // detained must still be evaluated
    $dropped = $makeStudent($divCs, StudentStatus::Dropped);
    $tcIssued = $makeStudent($divCs, StudentStatus::TcIssued);
    $comStudent = $makeStudent($divCom, StudentStatus::Active);

    // 1. Attendance: highRisk 50% (<75 => +40); boundary30 & boundary31 100% (=> 0)
    $s1 = AttendanceSession::query()->create(['subject_allocation_id' => $alloc->id, 'division_id' => $divCs->id, 'period_id' => $period->id, 'date' => today()->subDays(2)->toDateString(), 'marked_by' => $faculty->faculty->id]);
    $s1->forceFill(['submitted_at' => now()])->save();
    $s2 = AttendanceSession::query()->create(['subject_allocation_id' => $alloc->id, 'division_id' => $divCs->id, 'period_id' => $period->id, 'date' => today()->subDay()->toDateString(), 'marked_by' => $faculty->faculty->id]);
    $s2->forceFill(['submitted_at' => now()])->save();
    AttendanceRecord::query()->create(['session_id' => $s1->id, 'student_id' => $highRisk->id, 'status' => AttendanceStatus::Absent]);
    AttendanceRecord::query()->create(['session_id' => $s2->id, 'student_id' => $highRisk->id, 'status' => AttendanceStatus::Present]);
    AttendanceRecord::query()->create(['session_id' => $s1->id, 'student_id' => $boundary30->id, 'status' => AttendanceStatus::Present]);
    AttendanceRecord::query()->create(['session_id' => $s1->id, 'student_id' => $boundary31->id, 'status' => AttendanceStatus::Present]);

    // 2. 2 overdue unsubmitted assignments => +10 for highRisk (total 40+10 = 50 -> High); others submit 1
    $a1 = Assignment::factory()->create(['subject_allocation_id' => $alloc->id, 'due_at' => now()->subDays(2), 'created_by' => $faculty->id]);
    $a2 = Assignment::factory()->create(['subject_allocation_id' => $alloc->id, 'due_at' => now()->subDay(), 'created_by' => $faculty->id]);
    unset($a1, $a2);

    // 3. Fee overdue boundary: boundary30 due 30 days ago (0 pts) vs boundary31 due 31 days ago (+20 pts)
    $feeStructure = FeeStructure::factory()->create(['academic_year_id' => $year->id, 'course_id' => $bca->id]);
    $inv30 = StudentFee::factory()->create(['student_id' => $boundary30->id, 'academic_year_id' => $year->id, 'fee_structure_id' => $feeStructure->id, 'status' => FeeStatus::Overdue]);
    FeeInstallment::query()->create(['student_fee_id' => $inv30->id, 'sequence' => 1, 'due_date' => today()->subDays(30)->toDateString(), 'amount_paise' => 100000, 'status' => FeeStatus::Overdue]);

    $inv31 = StudentFee::factory()->create(['student_id' => $boundary31->id, 'academic_year_id' => $year->id, 'fee_structure_id' => $feeStructure->id, 'status' => FeeStatus::Overdue]);
    FeeInstallment::query()->create(['student_fee_id' => $inv31->id, 'sequence' => 1, 'due_date' => today()->subDays(31)->toDateString(), 'amount_paise' => 100000, 'status' => FeeStatus::Overdue]);

    // 4. Published fail vs unpublished fail on boundary30
    $publishedExam = Exam::factory()->create(['academic_year_id' => $year->id, 'semester_id' => $sem1->id, 'type' => ExamType::External, 'status' => ExamStatus::Published]);
    Result::factory()->create([
        'student_id' => $highRisk->id,
        'exam_id' => $publishedExam->id,
        'semester_id' => $sem1->id,
        'result_status' => ResultStatus::Fail,
        'backlog_count' => 1,
        'published_at' => now()->subDay(),
    ]);
    // Unpublished result for boundary30 must NOT count!
    $draftExam = Exam::factory()->create(['academic_year_id' => $year->id, 'semester_id' => $sem1->id, 'type' => ExamType::Internal, 'status' => ExamStatus::MarksEntry]);
    Result::factory()->create([
        'student_id' => $boundary30->id,
        'exam_id' => $draftExam->id,
        'semester_id' => $sem1->id,
        'result_status' => ResultStatus::Fail,
        'backlog_count' => 2,
        'published_at' => null,
    ]);

    $service = app(RiskReportService::class);
    $all = $service->evaluate(null);
    $byId = collect($all['rows'])->keyBy('student_id');

    expect($byId->has($dropped->id))->toBeFalse()
        ->and($byId->has($tcIssued->id))->toBeFalse()
        ->and($byId->get($highRisk->id)['score'])->toBe(80) // 40 att + 30 fail + 10 pending assignments
        ->and($byId->get($highRisk->id)['level'])->toBe(RiskLevel::High)
        ->and($byId->get($boundary30->id)['max_fee_overdue_days'])->toBe(30)
        ->and($byId->get($boundary30->id)['score'])->toBe(10) // only 2 assignments (0 fee, 0 unpublished fail)
        ->and($byId->get($boundary30->id)['level'])->toBe(RiskLevel::Low)
        ->and($byId->get($boundary31->id)['max_fee_overdue_days'])->toBe(31)
        ->and($byId->get($boundary31->id)['score'])->toBe(30) // 20 fee (>30d) + 10 assignments -> exact Medium boundary!
        ->and($byId->get($boundary31->id)['level'])->toBe(RiskLevel::Medium);

    // HOD only sees own CS department (no COM student)
    Livewire::actingAs($hodCs)->test(AtRiskStudents::class)
        ->assertSee($highRisk->enrollment_no)
        ->assertDontSee($comStudent->enrollment_no);

    Livewire::actingAs($admin)->test(AtRiskStudents::class)
        ->assertSee($comStudent->enrollment_no)
        ->set('level', RiskLevel::High->value)
        ->assertSee($highRisk->enrollment_no)
        ->assertDontSee($boundary31->enrollment_no);
});

it('evaluates 50 active students in at most 8 SQL queries (zero N+1)', function () {
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $dept = Department::factory()->create();
    $course = Course::factory()->withSemesters()->create(['department_id' => $dept->id]);
    $sem1 = $course->semesters()->where('number', 1)->firstOrFail();
    $div = Division::factory()->create(['course_id' => $course->id, 'semester_id' => $sem1->id, 'academic_year_id' => $year->id]);

    Student::factory()->count(50)->create([
        'course_id' => $course->id,
        'current_semester_id' => $sem1->id,
        'division_id' => $div->id,
        'academic_year_id' => $year->id,
        'status' => StudentStatus::Active,
    ]);

    $service = app(RiskReportService::class);
    DB::flushQueryLog();
    DB::enableQueryLog();

    $result = $service->evaluate(null, academicYearId: $year->id);

    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($result['counts']['total'])->toBe(50)
        ->and($queries)->toBeLessThanOrEqual(8);
});

it('counts only overdue assignments from the evaluated academic year in the risk score', function () {
    $oldYear = AcademicYear::factory()->startingIn(2025)->create();
    $year = AcademicYear::factory()->startingIn(2026)->current()->create();
    $dept = Department::factory()->create();
    $course = Course::factory()->withSemesters()->create(['department_id' => $dept->id]);
    $sem1 = $course->semesters()->where('number', 1)->firstOrFail();
    $sem2 = $course->semesters()->where('number', 2)->firstOrFail();
    $oldDiv = Division::factory()->create(['course_id' => $course->id, 'semester_id' => $sem1->id, 'academic_year_id' => $oldYear->id]);
    $div = Division::factory()->create(['course_id' => $course->id, 'semester_id' => $sem2->id, 'academic_year_id' => $year->id]);
    $faculty = facultyIn($dept);

    $student = Student::factory()->create([
        'course_id' => $course->id,
        'current_semester_id' => $sem2->id,
        'division_id' => $div->id,
        'academic_year_id' => $year->id,
        'status' => StudentStatus::Active,
    ]);

    foreach ([[$oldYear, $oldDiv, $sem1, '2025-06-15'], [$year, $div, $sem2, '2026-06-15']] as [$y, $d, $sem, $at]) {
        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $y->id,
            'semester_id' => $sem->id,
            'division_id' => $d->id,
            'status' => EnrollmentStatus::Active,
            'enrolled_at' => $at,
        ]);
    }

    $oldSubject = Subject::factory()->create(['course_id' => $course->id, 'semester_id' => $sem1->id]);
    $oldAlloc = SubjectAllocation::factory()->create(['academic_year_id' => $oldYear->id, 'subject_id' => $oldSubject->id, 'division_id' => $oldDiv->id, 'faculty_id' => $faculty->faculty->id]);
    Assignment::factory()->count(2)->create(['subject_allocation_id' => $oldAlloc->id, 'due_at' => now()->subMonths(8), 'created_by' => $faculty->id]);

    $subject = Subject::factory()->create(['course_id' => $course->id, 'semester_id' => $sem2->id]);
    $alloc = SubjectAllocation::factory()->create(['academic_year_id' => $year->id, 'subject_id' => $subject->id, 'division_id' => $div->id, 'faculty_id' => $faculty->faculty->id]);
    Assignment::factory()->create(['subject_allocation_id' => $alloc->id, 'due_at' => now()->subDay(), 'created_by' => $faculty->id]);

    $row = collect(app(RiskReportService::class)->evaluate(null, academicYearId: $year->id)['rows'])
        ->firstWhere('student_id', $student->id);

    // Old year's 2 missed assignments must not add the +10 pending-assignments weight.
    expect($row['pending_assignments'])->toBe(1)
        ->and($row['score'])->toBe(0);

    $oldRow = collect(app(RiskReportService::class)->evaluate(null, academicYearId: $oldYear->id)['rows'])
        ->firstWhere('student_id', $student->id);

    expect($oldRow['pending_assignments'])->toBe(2);
});
