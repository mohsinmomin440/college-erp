<?php

declare(strict_types=1);

use App\Actions\Fees\RecordPaymentAction;
use App\Enums\FeeStatus;
use App\Enums\LeaveType;
use App\Enums\PaymentMode;
use App\Enums\ResultStatus;
use App\Models\Notice;
use App\Models\Receipt;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentFee;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Attendance\LeaveService;
use App\Services\Dashboard\AccountantDashboardService;
use App\Services\Dashboard\AdminDashboardService;
use App\Services\Dashboard\FacultyDashboardService;
use App\Services\Dashboard\HodDashboardService;
use App\Services\Dashboard\StudentDashboardService;
use App\Services\Exams\ResultReportService;
use App\Services\Fees\FeeReportService;
use App\Services\Reports\RiskReportService;
use App\Support\Money;
use Database\Seeders\PerformanceDataSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7C regression & bounded-query verification:
 * - Pinned outputs ensure index/query optimizations preserve exact math & order.
 * - Query counts on 100 students must stay equal to (or below) 10 students (O(1) queries).
 */
function countQueries(callable $fn): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $fn();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('produces exact deterministic report and dashboard outputs on the seeded dataset', function (): void {
    $fx = app(PerformanceDataSeeder::class)->seedDataset(40, 2, 'PIN');
    $fx['sampleStudent']->load('user');
    $fx['hod']->load('roles', 'faculty');
    $fx['faculty']->load('roles', 'faculty');
    $fx['admin']->load('roles');

    $attendance = app(AttendanceReportService::class);
    $fees = app(FeeReportService::class);
    $results = app(ResultReportService::class);
    $risk = app(RiskReportService::class);

    $divSheet = $attendance->forDivision($fx['divisions'][0]);
    expect($divSheet['subjects']->pluck('code')->all())->toBe(['PINCS-101', 'PINCS-102', 'PINCS-103'])
        ->and($divSheet['students'])->toHaveCount(10)
        ->and($divSheet['students'][0]['band'])->toBe('shortage')
        ->and($divSheet['students'][1]['band'])->toBe('ok');

    $shortages = $attendance->shortages();
    expect($shortages)->toHaveCount(24)
        ->and($shortages->where('band', 'shortage'))->toHaveCount(24);

    $defaulters = $fees->defaulters();
    expect($defaulters)->toHaveCount(10)
        ->and($defaulters->sum('overdue'))->toBe(10 * 1275000);

    $headWise = $fees->headWise($fx['year']->id);
    expect($headWise)->toHaveCount(1)
        ->and($headWise[0]['head'])->toBe('Tuition')
        ->and($headWise[0]['billed'])->toBe(100000000)
        ->and($headWise[0]['collected'])->toBe(62500000);

    $forecast = $fees->forecast();
    expect($forecast)->toHaveCount(2);

    $ranks = $results->rankList($fx['exam']);
    expect($ranks['provisional'])->toBeFalse()
        ->and($ranks['rows'])->toHaveCount(18)
        ->and($ranks['rows'][0]['rank'])->toBe(1)
        ->and($ranks['rows'][0]['sgpa'])->toBe('7.70');

    $subjectAnalysis = $results->subjectAnalysis($fx['exam']);
    expect($subjectAnalysis['rows'])->toHaveCount(3)
        ->and($subjectAnalysis['rows'][0]['appeared'])->toBe(20)
        ->and($subjectAnalysis['rows'][0]['passed'])->toBe(18);

    $cgpa = $results->cgpaDistribution($fx['year']->id);
    expect($cgpa['total'])->toBe(20)
        ->and($cgpa['average_cgpa'])->toBe('6.12');

    $riskEval = $risk->evaluate(null, academicYearId: $fx['year']->id);
    expect($riskEval['counts']['total'])->toBe(40)
        ->and($riskEval['rows'][0]['score'])->toBeGreaterThan(0);

    $admin = app(AdminDashboardService::class)->metrics($fx['year']->id, false);
    expect($admin['kpis']['activeStudents'])->toBe(40)
        ->and($admin['kpis']['activeFaculty'])->toBe(4)
        ->and($admin['kpis']['feeBilledPaise'])->toBe(100000000)
        ->and($admin['kpis']['feeCollectedPaise'])->toBe(62500000);

    $hod = app(HodDashboardService::class)->metrics($fx['hod'], $fx['year']->id, false);
    expect($hod['hasDepartment'])->toBeTrue()
        ->and($hod['kpis']['departmentStudents'])->toBe(20)
        ->and($hod['kpis']['departmentFaculty'])->toBe(2);

    $acc = app(AccountantDashboardService::class)->metrics($fx['year']->id, false);
    expect($acc['kpis']['defaultersCount'])->toBe(10)
        ->and($acc['topDefaulters'])->toHaveCount(5);

    $fac = app(FacultyDashboardService::class)->forUser($fx['faculty'], $fx['year']->id);
    expect($fac['hasFaculty'])->toBeTrue();

    $stu = app(StudentDashboardService::class)->forStudent($fx['sampleStudent'], $fx['sampleStudent']->user);
    expect($stu['kpis']['feeDuePaise'])->toBe(0);
});

it('keeps SQL query counts O(1) bounded between 10 and 100 students across reports, dashboards, and API lists', function (): void {
    $measureAll = function (array $fx): array {
        $fx['sampleStudent']->load('user');
        $fx['hod']->load('roles', 'faculty');
        $fx['faculty']->load('roles', 'faculty');
        $fx['admin']->load('roles');

        Cache::flush();

        // Warm settings cache before query measurements so cold boot settings fetch doesn't skew individual methods.
        setting('attendance.min_percent');

        return [
            'student_index_admin' => countQueries(fn () => Student::query()->visibleTo($fx['admin'])->with(['user:id,name,email', 'course:id,code', 'currentSemester:id,number', 'division:id,name'])->paginate(25)),
            'student_index_faculty' => countQueries(fn () => Student::query()->visibleTo($fx['faculty'])->with(['user:id,name,email', 'course:id,code', 'currentSemester:id,number', 'division:id,name'])->paginate(25)),
            'att_for_division' => countQueries(fn () => app(AttendanceReportService::class)->forDivision($fx['divisions'][0])),
            'att_shortages' => countQueries(fn () => app(AttendanceReportService::class)->shortages()),
            'att_compliance' => countQueries(fn () => app(AttendanceReportService::class)->compliance(today()->startOfMonth(), today())),
            'fee_defaulters' => countQueries(fn () => app(FeeReportService::class)->defaulters()),
            'fee_head_wise' => countQueries(fn () => app(FeeReportService::class)->headWise($fx['year']->id)),
            'fee_forecast' => countQueries(fn () => app(FeeReportService::class)->forecast()),
            'res_rank_list' => countQueries(fn () => app(ResultReportService::class)->rankList($fx['exam'])),
            'res_subject_analysis' => countQueries(fn () => app(ResultReportService::class)->subjectAnalysis($fx['exam'])),
            'res_cgpa' => countQueries(fn () => app(ResultReportService::class)->cgpaDistribution($fx['year']->id)),
            'risk_eval' => countQueries(fn () => app(RiskReportService::class)->evaluate(null, academicYearId: $fx['year']->id)),
            'dash_admin' => countQueries(fn () => app(AdminDashboardService::class)->metrics($fx['year']->id, false)),
            'dash_hod' => countQueries(fn () => app(HodDashboardService::class)->metrics($fx['hod'], $fx['year']->id, false)),
            'dash_accountant' => countQueries(fn () => app(AccountantDashboardService::class)->metrics($fx['year']->id, false)),
            'dash_faculty' => countQueries(fn () => app(FacultyDashboardService::class)->forUser($fx['faculty'], $fx['year']->id)),
            'dash_student' => countQueries(fn () => app(StudentDashboardService::class)->forStudent($fx['sampleStudent'], $fx['sampleStudent']->user)),
            'api_notices' => countQueries(fn () => Notice::query()->live()->visibleTo($fx['sampleStudent']->user)->with(['creator:id,name', 'attachment:id,original_name,mime,size', 'reads' => fn ($q) => $q->where('user_id', $fx['sampleStudent']->user_id)])->ordered()->paginate(25)),
            'api_receipts' => countQueries(fn () => Receipt::query()->whereHas('payment', fn ($q) => $q->where('student_id', $fx['sampleStudent']->id))->with(['payment:id,student_fee_id,student_id,mode,status,reference_no,instrument_no,paid_at', 'payment.invoice:id,invoice_no', 'refund:id,amount_paise,reason,status'])->orderByDesc('issued_at')->orderByDesc('id')->paginate(25)),
            'api_results' => countQueries(fn () => Result::query()->visibleTo($fx['sampleStudent']->user)->where('student_id', $fx['sampleStudent']->id)->whereNotNull('published_at')->where('result_status', '!=', ResultStatus::Withheld)->with(['exam:id,name,type,academic_year_id', 'exam.academicYear:id,name', 'semester:id,number,name'])->orderByDesc('published_at')->orderByDesc('id')->paginate(25)),
        ];
    };

    $fx10 = app(PerformanceDataSeeder::class)->seedDataset(12, 2, 'Q10');
    $q10 = $measureAll($fx10);

    $fx100 = app(PerformanceDataSeeder::class)->seedDataset(100, 2, 'Q100');
    $q100 = $measureAll($fx100);

    foreach ($q10 as $key => $count10) {
        expect($q100[$key])->toBeLessThanOrEqual($count10, "Query count grew for [{$key}] from {$count10} (12 students) to {$q100[$key]} (100 students).");
    }
});

it('invalidates cached Admin, HOD, and Accountant dashboards when underlying operational data mutates', function (): void {
    $fx = app(PerformanceDataSeeder::class)->seedDataset(8, 2, 'INV');
    $fx['hod']->load('roles', 'faculty');

    Cache::flush();

    $adminSvc = app(AdminDashboardService::class);
    $hodSvc = app(HodDashboardService::class);
    $accSvc = app(AccountantDashboardService::class);

    $beforeAdmin = $adminSvc->metrics($fx['year']->id);
    $hodSvc->metrics($fx['hod'], $fx['year']->id);
    $beforeAcc = $accSvc->metrics($fx['year']->id);

    expect(countQueries(fn () => $adminSvc->metrics($fx['year']->id)))->toBe(0);

    // Mutate leave -> Admin & HOD cache keys must advance and reflect the new pending leave count.
    $beforePending = $beforeAdmin['kpis']['pendingLeaves'];
    $beforeAdminKey = AdminDashboardService::cacheKey($fx['year']->id);
    $beforeHodKey = HodDashboardService::cacheKey([$fx['departments'][0]->id], $fx['year']->id);

    app(LeaveService::class)->apply(
        $fx['sampleStudent'],
        now()->addDays(2),
        now()->addDays(3),
        LeaveType::Personal,
        'Cache invalidation check',
    );

    expect(AdminDashboardService::cacheKey($fx['year']->id))->not->toBe($beforeAdminKey)
        ->and(HodDashboardService::cacheKey([$fx['departments'][0]->id], $fx['year']->id))->not->toBe($beforeHodKey)
        ->and($adminSvc->metrics($fx['year']->id)['kpis']['pendingLeaves'])->toBe($beforePending + 1);

    // Mutate fees -> Accountant cache key must advance.
    $beforeAccKey = AccountantDashboardService::cacheKey($fx['year']->id);
    $overdueInvoice = StudentFee::query()->where('status', FeeStatus::Overdue)->firstOrFail();

    app(RecordPaymentAction::class)->counter(
        $overdueInvoice,
        Money::ofPaise(100000),
        PaymentMode::Cash,
        null,
        'PERF-INV-REF-1',
        $fx['accountant'],
        'Cache test',
    );

    expect(AccountantDashboardService::cacheKey($fx['year']->id))->not->toBe($beforeAccKey)
        ->and($accSvc->metrics($fx['year']->id)['kpis']['collectedTodayPaise'])->toBe($beforeAcc['kpis']['collectedTodayPaise'] + 100000);
});
