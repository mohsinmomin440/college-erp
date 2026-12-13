<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\AdmissionStatus;
use App\Enums\ApprovalStatus;
use App\Enums\CertificateStatus;
use App\Enums\FeeStatus;
use App\Enums\LeaveStatus;
use App\Enums\PaymentStatus;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Models\AcademicYear;
use App\Models\Notice;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Reports\RiskReportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Institution-wide Admin / Super Admin dashboard aggregates (Phase 6E §7.2).
 *
 * Included populations:
 * - activeStudents: students with `deleted_at IS NULL` and `status` in (`active`, `detained`).
 * - activeFaculty: faculties with `deleted_at IS NULL` linked to active `users` (`deleted_at IS NULL AND status = 'active'`).
 * - overallAttendancePercent: submitted sessions (`submitted_at IS NOT NULL`) in current academic year via AttendanceCalculator.
 * - feeCollection: non-cancelled `student_fees` in current academic year (`SUM(paid_paise) / SUM(net_paise)`).
 * - highRiskCount: delegated to RiskReportService (`active` + `detained` students).
 *
 * Aggregates are cached for 5 minutes per (year, date).
 */
final class AdminDashboardService
{
    public function __construct(
        private readonly AttendanceReportService $attendanceReports,
        private readonly RiskReportService $riskReports,
    ) {}

    public static function cacheKey(int $yearId): string
    {
        return 'dashboard.admin.v'.DashboardCache::version('admin').'.y'.$yearId.'.'.today()->toDateString().'.'.app()->getLocale();
    }

    /** @return array<string, mixed> */
    public function metrics(?int $academicYearId = null, bool $useCache = true): array
    {
        $currentYear = $academicYearId === null ? AcademicYear::current() : null;
        $yearId = $academicYearId ?? ($currentYear !== null ? $currentYear->id : 0);

        if (! $useCache) {
            return $this->compute($yearId);
        }

        return Cache::remember(
            self::cacheKey($yearId),
            now()->addMinutes(5),
            fn (): array => $this->compute($yearId),
        );
    }

    /** @return Collection<int, Notice> */
    public function recentNotices(User $viewer, int $limit = 5): Collection
    {
        return Notice::query()
            ->visibleTo($viewer)
            ->live()
            ->ordered()
            ->with('creator:id,name')
            ->limit($limit)
            ->get();
    }

    /** @return array<string, mixed> */
    private function compute(int $yearId): array
    {
        $enrolledStatuses = [StudentStatus::Active->value, StudentStatus::Detained->value];

        $activeStudents = (int) DB::table('students')
            ->whereNull('deleted_at')
            ->whereIn('status', $enrolledStatuses)
            ->count();

        $activeFaculty = (int) DB::table('faculties as f')
            ->join('users as u', 'u.id', '=', 'f.user_id')
            ->whereNull('f.deleted_at')
            ->whereNull('u.deleted_at')
            ->where('u.status', UserStatus::Active->value)
            ->count();

        $overallAttendance = $yearId > 0 ? $this->overallAttendance($yearId) : null;

        $feeTotals = $yearId > 0
            ? DB::table('student_fees')
                ->where('academic_year_id', $yearId)
                ->where('status', '!=', FeeStatus::Cancelled->value)
                ->selectRaw('COALESCE(SUM(net_paise), 0) as net_total, COALESCE(SUM(paid_paise), 0) as paid_total')
                ->first()
            : null;

        $feeBilledPaise = $feeTotals !== null ? (int) $feeTotals->net_total : 0;
        $feeCollectedPaise = $feeTotals !== null ? (int) $feeTotals->paid_total : 0;
        $feeCollectionRate = $feeBilledPaise > 0
            ? round(($feeCollectedPaise / $feeBilledPaise) * 100, 1)
            : 0.0;

        $openAdmissionStatuses = array_map(
            static fn (AdmissionStatus $s): string => $s->value,
            AdmissionStatus::open(),
        );

        $pendingAdmissions = $yearId > 0
            ? (int) DB::table('admissions')
                ->where('academic_year_id', $yearId)
                ->whereIn('status', $openAdmissionStatuses)
                ->count()
            : 0;

        $pendingLeaves = (int) DB::table('leave_requests')
            ->where('status', LeaveStatus::Pending->value)
            ->count();

        $pendingCertificates = (int) DB::table('certificate_requests')
            ->where('status', CertificateStatus::Requested->value)
            ->count();

        $pendingRefunds = (int) DB::table('refunds')
            ->where('status', ApprovalStatus::Requested->value)
            ->count();

        $pendingConcessions = (int) DB::table('concessions')
            ->where('status', ApprovalStatus::Requested->value)
            ->count();

        $riskCounts = $this->riskReports->evaluate(null, academicYearId: $yearId > 0 ? $yearId : null)['counts'];

        return [
            'kpis' => [
                'activeStudents' => $activeStudents,
                'activeFaculty' => $activeFaculty,
                'overallAttendancePercent' => $overallAttendance,
                'feeBilledPaise' => $feeBilledPaise,
                'feeCollectedPaise' => $feeCollectedPaise,
                'feeCollectionRatePercent' => $feeCollectionRate,
                'pendingAdmissions' => $pendingAdmissions,
                'pendingLeaves' => $pendingLeaves,
                'pendingCertificates' => $pendingCertificates,
                'pendingRefunds' => $pendingRefunds,
                'pendingConcessions' => $pendingConcessions,
                'pendingApprovalsCount' => $pendingAdmissions + $pendingLeaves + $pendingCertificates + $pendingRefunds + $pendingConcessions,
                'highRiskCount' => $riskCounts['high'],
                'mediumRiskCount' => $riskCounts['medium'],
            ],
            'charts' => [
                'studentsByCourse' => $this->studentsByCourseChart($enrolledStatuses),
                'attendanceMonthly' => $this->attendanceTrendChart($yearId),
                'feeMonthly' => $this->feeCollectionTrendChart(),
            ],
        ];
    }

    private function overallAttendance(int $yearId): ?float
    {
        $row = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
            ->join('subject_allocations as a', 'a.id', '=', 's.subject_allocation_id')
            ->where('a.academic_year_id', $yearId)
            ->whereNotNull('s.submitted_at')
            ->selectRaw("SUM(CASE WHEN r.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN r.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN r.status = 'leave' THEN 1 ELSE 0 END) as leave_count")
            ->first();

        if ($row === null) {
            return null;
        }

        return AttendanceCalculator::fromSettings()->summarize([
            'present' => (int) $row->present,
            'absent' => (int) $row->absent,
            'late' => (int) $row->late,
            'leave' => (int) $row->leave_count,
        ])['percent'];
    }

    /**
     * @param  list<string>  $enrolledStatuses
     * @return array<string, mixed>
     */
    private function studentsByCourseChart(array $enrolledStatuses): array
    {
        $rows = DB::table('courses as c')
            ->leftJoin('students as st', function ($join) use ($enrolledStatuses): void {
                $join->on('st.course_id', '=', 'c.id')
                    ->whereNull('st.deleted_at')
                    ->whereIn('st.status', $enrolledStatuses);
            })
            ->where('c.is_active', true)
            ->groupBy('c.id', 'c.code')
            ->orderBy('c.code')
            ->selectRaw('c.code, COUNT(st.id) as total')
            ->get();

        $labels = [];
        $data = [];

        foreach ($rows as $row) {
            $labels[] = (string) $row->code;
            $data[] = (int) $row->total;
        }

        return [
            'type' => 'bar',
            'title' => __('Active students by course'),
            'labels' => $labels,
            'datasets' => [[
                'label' => __('Students'),
                'data' => $data,
                'backgroundColor' => '#4f46e5',
                'borderRadius' => 6,
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function attendanceTrendChart(int $yearId): array
    {
        if ($yearId <= 0) {
            return ['type' => 'line', 'labels' => [], 'datasets' => []];
        }

        $monthly = $this->attendanceReports->monthWise($yearId);
        $labels = [];
        $data = [];

        foreach ($monthly as $row) {
            $labels[] = $row['month_label'];
            $data[] = $row['percent'] ?? 0.0;
        }

        return [
            'type' => 'line',
            'title' => __('Monthly attendance %'),
            'suggestedMax' => 100,
            'labels' => $labels,
            'datasets' => [[
                'label' => __('Attendance %'),
                'data' => $data,
                'borderColor' => '#0ea5e9',
                'backgroundColor' => 'rgba(14, 165, 233, 0.15)',
                'fill' => true,
                'tension' => 0.3,
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function feeCollectionTrendChart(): array
    {
        $start = today()->subMonths(5)->startOfMonth();

        $rows = DB::table('payments')
            ->whereIn('status', [PaymentStatus::Captured->value, PaymentStatus::Refunded->value])
            ->where('paid_at', '>=', $start)
            ->groupByRaw('YEAR(paid_at), MONTH(paid_at)')
            ->orderByRaw('YEAR(paid_at) ASC, MONTH(paid_at) ASC')
            ->selectRaw('YEAR(paid_at) as yr, MONTH(paid_at) as mo, COALESCE(SUM(amount_paise - refunded_paise), 0) as net_paise')
            ->get();

        $byMonth = [];

        foreach ($rows as $row) {
            $byMonth[sprintf('%04d-%02d', (int) $row->yr, (int) $row->mo)] = round(((int) $row->net_paise) / 100, 2);
        }

        $labels = [];
        $data = [];

        for ($i = 5; $i >= 0; $i--) {
            /** @var Carbon $month */
            $month = today()->subMonths($i)->startOfMonth();
            $key = $month->format('Y-m');
            $labels[] = $month->translatedFormat('M Y');
            $data[] = $byMonth[$key] ?? 0.0;
        }

        return [
            'type' => 'bar',
            'title' => __('Monthly net fee collection (₹)'),
            'labels' => $labels,
            'datasets' => [[
                'label' => __('Collected (₹)'),
                'data' => $data,
                'backgroundColor' => '#10b981',
                'borderRadius' => 6,
            ]],
        ];
    }
}
