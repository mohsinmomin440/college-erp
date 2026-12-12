<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\FeeStatus;
use App\Enums\ResultStatus;
use App\Enums\RiskLevel;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Services\Assignments\AssignmentService;
use App\Services\Attendance\AttendanceReportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Queries active + detained students and computes risk scores in fixed O(1) SQL queries (Phase 6D §6.3).
 *
 * Included students: `students.status` in (`active`, `detained`) with `deleted_at IS NULL`.
 * Excludes: `dropped`, `tc_issued`, `passed_out`.
 */
final class RiskReportService
{
    public function __construct(
        private readonly AttendanceReportService $attendanceReports,
        private readonly AssignmentService $assignments,
    ) {}

    /**
     * @param  list<int>|null  $departmentIds  null = all departments, [] = none
     * @return array{rows: list<array{student_id: int, enrollment_no: string, name: string, status: string, course_code: string, division_name: string, semester_number: int, attendance_percent: ?float, failed_subjects: int, max_fee_overdue_days: int, pending_assignments: int, score: int, level: RiskLevel, drivers: list<string>}>, counts: array{total: int, high: int, medium: int, low: int}}
     */
    public function evaluate(
        ?array $departmentIds = null,
        ?int $courseId = null,
        ?int $divisionId = null,
        ?RiskLevel $levelFilter = null,
        ?int $academicYearId = null,
        bool $atRiskOnly = false,
    ): array {
        $emptyCounts = ['total' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];

        if ($departmentIds === []) {
            return ['rows' => [], 'counts' => $emptyCounts];
        }

        // Query 1: Active & detained students + course/division/semester metadata in one query.
        $students = DB::table('students as st')
            ->join('users as u', 'u.id', '=', 'st.user_id')
            ->join('courses as c', 'c.id', '=', 'st.course_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'st.division_id')
            ->join('semesters as sem', 'sem.id', '=', 'st.current_semester_id')
            ->whereNull('st.deleted_at')
            ->whereIn('st.status', [StudentStatus::Active->value, StudentStatus::Detained->value])
            ->when($departmentIds !== null, fn ($q) => $q->whereIn('c.department_id', $departmentIds))
            ->when($courseId !== null, fn ($q) => $q->where('st.course_id', $courseId))
            ->when($divisionId !== null, fn ($q) => $q->where('st.division_id', $divisionId))
            ->orderBy('st.enrollment_no')
            ->get([
                'st.id',
                'st.enrollment_no',
                'st.status',
                'u.name as student_name',
                'c.code as course_code',
                'd.name as division_name',
                'sem.number as semester_number',
            ]);

        if ($students->isEmpty()) {
            return ['rows' => [], 'counts' => $emptyCounts];
        }

        /** @var list<int> $studentIds */
        $studentIds = $students->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $yearId = $academicYearId ?? AcademicYear::current()?->id;

        // Query 2: Attendance % across submitted sessions via AttendanceReportService + AttendanceCalculator.
        $attendanceMap = $this->attendanceReports->overallPercentsForStudents($studentIds, $yearId);

        // Query 3: Failed subjects from latest published, non-withheld result per (student, semester).
        $failedMap = $this->failedSubjectCounts($studentIds);

        // Query 4: Oldest unpaid overdue fee installment days per student.
        $overdueMap = $this->maxOverdueDaysMap($studentIds);

        // Query 5: Overdue unsubmitted assignments in the evaluated academic year (same scope as attendance).
        $pendingMap = $this->assignments->pendingCountsForStudents($studentIds, $yearId);

        $scorer = RiskScoreService::fromSettings();
        $counts = $emptyCounts;
        $rows = [];

        foreach ($students as $st) {
            $sid = (int) $st->id;
            $att = $attendanceMap[$sid] ?? null;
            $failed = $failedMap[$sid] ?? 0;
            $overdueDays = $overdueMap[$sid] ?? 0;
            $pending = $pendingMap[$sid] ?? 0;

            $result = $scorer->calculate(new RiskInputs(
                attendancePercent: $att,
                failedSubjectsCount: $failed,
                maxFeeOverdueDays: $overdueDays,
                pendingAssignmentsCount: $pending,
            ));

            $counts['total']++;
            $counts[$result->level->value]++;

            if ($levelFilter !== null && $result->level !== $levelFilter) {
                continue;
            }

            if ($atRiskOnly && $result->level === RiskLevel::Low) {
                continue;
            }

            $rows[] = [
                'student_id' => $sid,
                'enrollment_no' => (string) $st->enrollment_no,
                'name' => (string) $st->student_name,
                'status' => (string) $st->status,
                'course_code' => (string) $st->course_code,
                'division_name' => $st->division_name !== null ? (string) $st->division_name : '—',
                'semester_number' => (int) $st->semester_number,
                'attendance_percent' => $att,
                'failed_subjects' => $failed,
                'max_fee_overdue_days' => $overdueDays,
                'pending_assignments' => $pending,
                'score' => $result->score,
                'level' => $result->level,
                'drivers' => $result->drivers,
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $byScore = $b['score'] <=> $a['score'];

            return $byScore !== 0 ? $byScore : strcmp($a['enrollment_no'], $b['enrollment_no']);
        });

        return ['rows' => $rows, 'counts' => $counts];
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, int>
     */
    private function failedSubjectCounts(array $studentIds): array
    {
        $rows = DB::table('results')
            ->whereIn('student_id', $studentIds)
            ->whereNotNull('published_at')
            ->where('result_status', '!=', ResultStatus::Withheld->value)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get(['student_id', 'semester_id', 'backlog_count', 'result_status']);

        /** @var array<string, bool> $seen */
        $seen = [];
        /** @var array<int, int> $counts */
        $counts = [];

        foreach ($rows as $row) {
            $sid = (int) $row->student_id;
            $key = $sid.':'.(int) $row->semester_id;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $failed = max(
                (int) $row->backlog_count,
                $row->result_status === ResultStatus::Fail->value ? 1 : 0,
            );

            if ($failed > 0) {
                $counts[$sid] = ($counts[$sid] ?? 0) + $failed;
            }
        }

        return $counts;
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, int>
     */
    private function maxOverdueDaysMap(array $studentIds): array
    {
        $today = today();

        $rows = DB::table('fee_installments as fi')
            ->join('student_fees as sf', 'sf.id', '=', 'fi.student_fee_id')
            ->whereIn('sf.student_id', $studentIds)
            ->where('sf.status', '!=', FeeStatus::Cancelled->value)
            ->where('fi.due_date', '<', $today->toDateString())
            ->where(function ($q): void {
                $q->whereColumn('fi.paid_paise', '<', 'fi.amount_paise')
                    ->orWhere('fi.status', FeeStatus::Overdue->value);
            })
            ->groupBy('sf.student_id')
            ->selectRaw('sf.student_id, MIN(fi.due_date) as earliest_due')
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $map[(int) $row->student_id] = (int) Carbon::parse((string) $row->earliest_due)
                ->startOfDay()
                ->diffInDays($today);
        }

        return $map;
    }
}
