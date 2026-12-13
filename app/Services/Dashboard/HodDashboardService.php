<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\LeaveStatus;
use App\Enums\MarkStatus;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Models\AcademicYear;
use App\Models\Notice;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Exams\ResultReportService;
use App\Services\Reports\RiskReportService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Department-scoped HOD dashboard metrics & charts (Phase 6E §7.2).
 *
 * Included populations:
 * - departmentStudents: enrolled (`active`, `detained`, `deleted_at IS NULL`) in courses belonging to HOD's department(s).
 * - departmentFaculty: `faculties` (`deleted_at IS NULL`) in HOD's department(s) linked to active users.
 * - departmentAttendancePercent: submitted sessions for divisions in HOD's department(s).
 * - shortageCount: distinct students flagged in AttendanceReportService::shortages($deptIds).
 * - atRiskHighCount: RiskReportService::evaluate($deptIds)['counts']['high'].
 *
 * Cached 5 minutes per (sorted department IDs, year, date).
 */
final class HodDashboardService
{
    public function __construct(
        private readonly AttendanceReportService $attendanceReports,
        private readonly ResultReportService $resultReports,
        private readonly RiskReportService $riskReports,
    ) {}

    /** @param  list<int>  $deptIds */
    public static function cacheKey(array $deptIds, int $yearId): string
    {
        $sorted = $deptIds;
        sort($sorted);

        return 'dashboard.hod.v'.DashboardCache::version('hod').'.d'.implode('_', $sorted).'.y'.$yearId.'.'.today()->toDateString().'.'.app()->getLocale();
    }

    /** @return array<string, mixed> */
    public function metrics(User $hod, ?int $academicYearId = null, bool $useCache = true): array
    {
        $deptIds = TimetablePolicy::hodDepartmentIds($hod);
        $currentYear = $academicYearId === null ? AcademicYear::current() : null;
        $yearId = $academicYearId ?? ($currentYear !== null ? $currentYear->id : 0);

        if ($deptIds === []) {
            return [
                'hasDepartment' => false,
                'kpis' => [
                    'departmentStudents' => 0,
                    'departmentFaculty' => 0,
                    'departmentAttendancePercent' => null,
                    'shortageStudentsCount' => 0,
                    'atRiskHighCount' => 0,
                    'pendingLeavesCount' => 0,
                    'pendingMarkVerificationsCount' => 0,
                ],
                'charts' => [
                    'attendanceByDivision' => ['type' => 'bar', 'labels' => [], 'datasets' => []],
                    'cgpaDistribution' => ['type' => 'bar', 'labels' => [], 'datasets' => []],
                ],
                'complianceWatch' => [],
            ];
        }

        if (! $useCache) {
            return $this->compute($deptIds, $yearId);
        }

        return Cache::remember(
            self::cacheKey($deptIds, $yearId),
            now()->addMinutes(5),
            fn (): array => $this->compute($deptIds, $yearId),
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

    /**
     * @param  list<int>  $deptIds
     * @return array<string, mixed>
     */
    private function compute(array $deptIds, int $yearId): array
    {
        $enrolledStatuses = [StudentStatus::Active->value, StudentStatus::Detained->value];

        $departmentStudents = (int) DB::table('students as st')
            ->join('courses as c', 'c.id', '=', 'st.course_id')
            ->whereNull('st.deleted_at')
            ->whereIn('st.status', $enrolledStatuses)
            ->whereIn('c.department_id', $deptIds)
            ->count();

        $departmentFaculty = (int) DB::table('faculties as f')
            ->join('users as u', 'u.id', '=', 'f.user_id')
            ->whereNull('f.deleted_at')
            ->whereNull('u.deleted_at')
            ->where('u.status', UserStatus::Active->value)
            ->whereIn('f.department_id', $deptIds)
            ->count();

        $divStats = $yearId > 0 ? $this->divisionAttendance($deptIds, $yearId) : ['overall' => null, 'labels' => [], 'data' => []];
        $shortages = $this->attendanceReports->shortages($deptIds);
        $shortageStudentsCount = $shortages->pluck('student_id')->unique()->count();

        $atRiskHighCount = $this->riskReports->evaluate($deptIds, academicYearId: $yearId > 0 ? $yearId : null)['counts']['high'];

        $pendingLeavesCount = (int) DB::table('leave_requests as lr')
            ->join('students as st', 'st.id', '=', 'lr.student_id')
            ->join('courses as c', 'c.id', '=', 'st.course_id')
            ->whereNull('st.deleted_at')
            ->whereIn('c.department_id', $deptIds)
            ->where('lr.status', LeaveStatus::Pending->value)
            ->count();

        $pendingMarkVerificationsCount = (int) DB::table('mark_sheets as ms')
            ->join('exams as e', 'e.id', '=', 'ms.exam_id')
            ->join('semesters as sem', 'sem.id', '=', 'e.semester_id')
            ->join('courses as c', 'c.id', '=', 'sem.course_id')
            ->whereIn('c.department_id', $deptIds)
            ->where('ms.status', MarkStatus::Submitted->value)
            ->count();

        $complianceRows = collect($this->attendanceReports->compliance(today()->startOfMonth(), today(), $deptIds))
            ->filter(fn (array $r): bool => $r['scheduled'] > 0)
            ->sortBy(fn (array $r): float => $r['percent'] ?? 0.0)
            ->take(5)
            ->map(fn (array $r): array => [
                'faculty_name' => $r['faculty']->user->name,
                'employee_code' => $r['faculty']->employee_code,
                'scheduled' => $r['scheduled'],
                'submitted' => $r['submitted'],
                'percent' => $r['percent'],
            ])
            ->values()
            ->all();

        $cgpa = $yearId > 0
            ? $this->resultReports->cgpaDistribution($yearId, departmentIds: $deptIds)
            : ['buckets' => []];

        $cgpaLabels = [];
        $cgpaData = [];

        foreach ($cgpa['buckets'] as $b) {
            $cgpaLabels[] = $b['band'];
            $cgpaData[] = $b['count'];
        }

        return [
            'hasDepartment' => true,
            'kpis' => [
                'departmentStudents' => $departmentStudents,
                'departmentFaculty' => $departmentFaculty,
                'departmentAttendancePercent' => $divStats['overall'],
                'shortageStudentsCount' => $shortageStudentsCount,
                'atRiskHighCount' => $atRiskHighCount,
                'pendingLeavesCount' => $pendingLeavesCount,
                'pendingMarkVerificationsCount' => $pendingMarkVerificationsCount,
            ],
            'charts' => [
                'attendanceByDivision' => [
                    'type' => 'bar',
                    'title' => __('Attendance % by division'),
                    'suggestedMax' => 100,
                    'labels' => $divStats['labels'],
                    'datasets' => [[
                        'label' => __('Attendance %'),
                        'data' => $divStats['data'],
                        'backgroundColor' => '#4f46e5',
                        'borderRadius' => 6,
                    ]],
                ],
                'cgpaDistribution' => [
                    'type' => 'bar',
                    'title' => __('CGPA band distribution'),
                    'labels' => $cgpaLabels,
                    'datasets' => [[
                        'label' => __('Students'),
                        'data' => $cgpaData,
                        'backgroundColor' => '#10b981',
                        'borderRadius' => 6,
                    ]],
                ],
            ],
            'complianceWatch' => $complianceRows,
        ];
    }

    /**
     * @param  list<int>  $deptIds
     * @return array{overall: ?float, labels: list<string>, data: list<float>}
     */
    private function divisionAttendance(array $deptIds, int $yearId): array
    {
        $calc = AttendanceCalculator::fromSettings();

        $rows = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
            ->join('subject_allocations as a', 'a.id', '=', 's.subject_allocation_id')
            ->join('divisions as d', 'd.id', '=', 'a.division_id')
            ->join('courses as c', 'c.id', '=', 'd.course_id')
            ->join('semesters as sem', 'sem.id', '=', 'd.semester_id')
            ->where('a.academic_year_id', $yearId)
            ->whereNotNull('s.submitted_at')
            ->whereIn('c.department_id', $deptIds)
            ->groupBy('d.id', 'c.code', 'sem.number', 'd.name')
            ->orderBy('c.code')
            ->orderBy('sem.number')
            ->orderBy('d.name')
            ->selectRaw("d.id, c.code as course_code, sem.number as sem_num, d.name as div_name,
                SUM(CASE WHEN r.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN r.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN r.status = 'leave' THEN 1 ELSE 0 END) as leave_count")
            ->get();

        $totalPresent = 0;
        $totalAbsent = 0;
        $totalLate = 0;
        $totalLeave = 0;
        $labels = [];
        $data = [];

        foreach ($rows as $row) {
            $p = (int) $row->present;
            $a = (int) $row->absent;
            $lt = (int) $row->late;
            $lv = (int) $row->leave_count;

            $totalPresent += $p;
            $totalAbsent += $a;
            $totalLate += $lt;
            $totalLeave += $lv;

            $summary = $calc->summarize(['present' => $p, 'absent' => $a, 'late' => $lt, 'leave' => $lv]);
            $labels[] = $row->course_code.' S'.$row->sem_num.'·'.$row->div_name;
            $data[] = $summary['percent'] ?? 0.0;
        }

        $overall = $calc->summarize([
            'present' => $totalPresent,
            'absent' => $totalAbsent,
            'late' => $totalLate,
            'leave' => $totalLeave,
        ])['percent'];

        return ['overall' => $overall, 'labels' => $labels, 'data' => $data];
    }
}
