<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\MarkStatus;
use App\Models\AcademicYear;
use App\Models\Faculty;
use App\Models\Notice;
use App\Models\User;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Attendance\AttendanceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Faculty personal & real-time dashboard data (Phase 6E §7.2 — not cached across requests).
 */
final class FacultyDashboardService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AttendanceReportService $attendanceReports,
    ) {}

    /** @return array<string, mixed> */
    public function forUser(User $user, ?int $academicYearId = null): array
    {
        $currentYear = $academicYearId === null ? AcademicYear::current() : null;
        $yearId = $academicYearId ?? ($currentYear !== null ? $currentYear->id : 0);

        /** @var Faculty|null $faculty */
        $faculty = $user->faculty()->first();

        if ($faculty === null) {
            return [
                'hasFaculty' => false,
                'dayBlocker' => $this->attendance->dayBlocker(today()),
                'kpis' => [
                    'todayLecturesCount' => 0,
                    'markedTodayCount' => 0,
                    'pendingGradingCount' => 0,
                    'draftMarkSheetsCount' => 0,
                ],
                'charts' => [
                    'attendanceBySubject' => ['type' => 'bar', 'labels' => [], 'datasets' => []],
                    'submissionStatus' => ['type' => 'doughnut', 'labels' => [], 'datasets' => []],
                ],
                'todayLectures' => collect(),
                'ungradedSubmissions' => [],
                'recentNotices' => $this->recentNotices($user),
            ];
        }

        $todayLectures = $this->attendance->lecturesFor($faculty, today());
        $markedTodayCount = $todayLectures->filter(
            fn (array $row): bool => $row['session'] !== null && $row['session']->submitted_at !== null,
        )->count();

        $pendingGradingCount = (int) DB::table('assignment_submissions as sub')
            ->join('assignments as a', 'a.id', '=', 'sub.assignment_id')
            ->join('subject_allocations as sa', 'sa.id', '=', 'a.subject_allocation_id')
            ->whereNull('a.deleted_at')
            ->where('sa.faculty_id', $faculty->id)
            ->whereNull('sub.graded_at')
            ->count();

        $gradedCount = (int) DB::table('assignment_submissions as sub')
            ->join('assignments as a', 'a.id', '=', 'sub.assignment_id')
            ->join('subject_allocations as sa', 'sa.id', '=', 'a.subject_allocation_id')
            ->whereNull('a.deleted_at')
            ->where('sa.faculty_id', $faculty->id)
            ->when($yearId > 0, fn ($q) => $q->where('sa.academic_year_id', $yearId))
            ->whereNotNull('sub.graded_at')
            ->count();

        $ungradedInYearCount = (int) DB::table('assignment_submissions as sub')
            ->join('assignments as a', 'a.id', '=', 'sub.assignment_id')
            ->join('subject_allocations as sa', 'sa.id', '=', 'a.subject_allocation_id')
            ->whereNull('a.deleted_at')
            ->where('sa.faculty_id', $faculty->id)
            ->when($yearId > 0, fn ($q) => $q->where('sa.academic_year_id', $yearId))
            ->whereNull('sub.graded_at')
            ->count();

        $draftMarkSheetsCount = (int) DB::table('mark_sheets as ms')
            ->join('exams as e', 'e.id', '=', 'ms.exam_id')
            ->when($yearId > 0, fn ($q) => $q->where('e.academic_year_id', $yearId))
            ->whereIn('ms.status', [MarkStatus::Draft->value, MarkStatus::Returned->value])
            ->whereExists(function ($sub) use ($faculty): void {
                $sub->selectRaw('1')
                    ->from('subject_allocations as sa')
                    ->whereColumn('sa.academic_year_id', 'e.academic_year_id')
                    ->whereColumn('sa.subject_id', 'ms.subject_id')
                    ->whereColumn('sa.division_id', 'ms.division_id')
                    ->where('sa.faculty_id', $faculty->id);
            })
            ->count();

        $ungradedList = DB::table('assignment_submissions as sub')
            ->join('assignments as a', 'a.id', '=', 'sub.assignment_id')
            ->join('subject_allocations as sa', 'sa.id', '=', 'a.subject_allocation_id')
            ->join('subjects as sub_m', 'sub_m.id', '=', 'sa.subject_id')
            ->join('students as st', 'st.id', '=', 'sub.student_id')
            ->join('users as u', 'u.id', '=', 'st.user_id')
            ->whereNull('a.deleted_at')
            ->whereNull('st.deleted_at')
            ->where('sa.faculty_id', $faculty->id)
            ->whereNull('sub.graded_at')
            ->orderBy('sub.submitted_at')
            ->limit(6)
            ->get([
                'a.id as assignment_id',
                'a.title as assignment_title',
                'sub_m.code as subject_code',
                'u.name as student_name',
                'st.enrollment_no',
                'sub.submitted_at',
                'sub.is_late',
            ])
            ->map(static fn (object $row): array => [
                'assignment_id' => (int) $row->assignment_id,
                'assignment_title' => (string) $row->assignment_title,
                'subject_code' => (string) $row->subject_code,
                'student_name' => (string) $row->student_name,
                'enrollment_no' => (string) $row->enrollment_no,
                'submitted_at' => (string) $row->submitted_at,
                'is_late' => (bool) $row->is_late,
            ])
            ->all();

        $subjectAttendance = $yearId > 0
            ? $this->attendanceReports->subjectWise($yearId, facultyId: $faculty->id)
            : [];

        $attLabels = [];
        $attData = [];

        foreach ($subjectAttendance as $row) {
            $attLabels[] = $row['subject_code'].' ('.$row['division_label'].')';
            $attData[] = $row['percent'] ?? 0.0;
        }

        $submissionChart = ($gradedCount + $ungradedInYearCount) > 0
            ? [
                'type' => 'doughnut',
                'title' => 'Assignment grading progress',
                'legend' => true,
                'labels' => ['Graded', 'Pending grading'],
                'datasets' => [[
                    'data' => [$gradedCount, $ungradedInYearCount],
                    'backgroundColor' => ['#10b981', '#f59e0b'],
                ]],
            ]
            : ['type' => 'doughnut', 'labels' => [], 'datasets' => []];

        return [
            'hasFaculty' => true,
            'dayBlocker' => $this->attendance->dayBlocker(today()),
            'kpis' => [
                'todayLecturesCount' => $todayLectures->count(),
                'markedTodayCount' => $markedTodayCount,
                'pendingGradingCount' => $pendingGradingCount,
                'draftMarkSheetsCount' => $draftMarkSheetsCount,
            ],
            'charts' => [
                'attendanceBySubject' => [
                    'type' => 'bar',
                    'title' => 'Average attendance % by allocated subject',
                    'suggestedMax' => 100,
                    'labels' => $attLabels,
                    'datasets' => [[
                        'label' => 'Attendance %',
                        'data' => $attData,
                        'backgroundColor' => '#4f46e5',
                        'borderRadius' => 6,
                    ]],
                ],
                'submissionStatus' => $submissionChart,
            ],
            'todayLectures' => $todayLectures,
            'ungradedSubmissions' => $ungradedList,
            'recentNotices' => $this->recentNotices($user),
        ];
    }

    /** @return Collection<int, Notice> */
    private function recentNotices(User $user, int $limit = 5): Collection
    {
        return Notice::query()
            ->visibleTo($user)
            ->live()
            ->ordered()
            ->with('creator:id,name')
            ->limit($limit)
            ->get();
    }
}
