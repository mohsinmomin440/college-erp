<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\ExamStatus;
use App\Enums\FeeStatus;
use App\Enums\ResultStatus;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\Notice;
use App\Models\Result;
use App\Models\Student;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use App\Services\Attendance\AttendanceReportService;
use App\Services\Attendance\AttendanceService;
use App\Services\Core\SettingsService;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Student & Parent real-time personal dashboard data (Phase 6E §7.2 — not cached).
 * Unpublished and withheld results are never exposed.
 */
final class StudentDashboardService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AttendanceReportService $attendanceReports,
        private readonly AssignmentService $assignments,
        private readonly SettingsService $settings,
    ) {}

    /** @return array<string, mixed> */
    public function forStudent(Student $student, User $viewer): array
    {
        $student->loadMissing(['user:id,name', 'course:id,code,name', 'currentSemester:id,number,name', 'division:id,name']);

        $currentYear = AcademicYear::current();
        $yearId = $currentYear !== null ? $currentYear->id : $student->academic_year_id;
        $attData = $this->attendanceReports->forStudent($student);
        $overallAttendance = $attData['overall']['percent'];
        $minPercent = $this->settings->int('attendance.min_percent', (int) config('erp.attendance.min_percent', 75));

        $overdueAssignmentsCount = $this->assignments->pendingCountForStudent($student);

        $openAssignments = Assignment::query()
            ->forStudent($student)
            ->with(['allocation.subject:id,code,name'])
            ->whereDoesntHave('submissions', fn ($q) => $q->where('student_id', $student->id))
            ->orderBy('due_at')
            ->limit(6)
            ->get();

        $feeDuePaise = (int) DB::table('fee_installments as fi')
            ->join('student_fees as sf', 'sf.id', '=', 'fi.student_fee_id')
            ->where('sf.student_id', $student->id)
            ->where('sf.status', '!=', FeeStatus::Cancelled->value)
            ->selectRaw('COALESCE(SUM(GREATEST(0, CAST(fi.amount_paise AS SIGNED) - CAST(fi.paid_paise AS SIGNED)) + GREATEST(0, CAST(fi.fine_paise AS SIGNED) - CAST(fi.fine_paid_paise AS SIGNED))), 0) as due_total')
            ->value('due_total');

        $publishedResults = Result::query()
            ->with(['semester:id,number,name', 'exam:id,name,status'])
            ->where('student_id', $student->id)
            ->whereNotNull('published_at')
            ->where('result_status', '!=', ResultStatus::Withheld)
            ->whereHas('exam', fn ($q) => $q->where('status', ExamStatus::Published))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        /** @var array<int, Result> $effectiveBySem */
        $effectiveBySem = [];

        foreach ($publishedResults as $result) {
            $semNum = $result->semester->number;

            if (! isset($effectiveBySem[$semNum])) {
                $effectiveBySem[$semNum] = $result;
            }
        }

        ksort($effectiveBySem);

        $latestResult = $publishedResults->first();
        $latestCgpa = DB::table('cgpa_snapshots as cs')
            ->join('exams as e', 'e.id', '=', 'cs.exam_id')
            ->join('semesters as sem', 'sem.id', '=', 'cs.semester_id')
            ->where('cs.student_id', $student->id)
            ->where('e.status', ExamStatus::Published->value)
            ->whereNotNull('cs.cgpa')
            ->whereExists(function ($q): void {
                $q->selectRaw('1')
                    ->from('results as r')
                    ->whereColumn('r.student_id', 'cs.student_id')
                    ->whereColumn('r.semester_id', 'cs.semester_id')
                    ->whereNotNull('r.published_at')
                    ->where('r.result_status', '!=', ResultStatus::Withheld->value);
            })
            ->orderByDesc('sem.number')
            ->orderByDesc('cs.id')
            ->value('cs.cgpa');

        // Subject attendance bar chart
        $attLabels = [];
        $attPercents = [];

        foreach ($attData['subjects'] as $sub) {
            $attLabels[] = $sub['code'];
            $attPercents[] = $sub['percent'] ?? 0.0;
        }

        // SGPA line chart across published semesters
        $sgpaLabels = [];
        $sgpaData = [];

        foreach ($effectiveBySem as $semNum => $res) {
            if ($res->sgpa === null) {
                continue;
            }

            $sgpaLabels[] = __('Sem :number', ['number' => $semNum]);
            $sgpaData[] = (float) $res->sgpa;
        }

        $dayBlocker = $this->attendance->dayBlocker(today());
        $todayTimetable = collect();

        if ($student->status->isEnrolled() && $student->division_id !== null && $dayBlocker === null) {
            $batchIds = $student->batches()->pluck('batches.id')->map(fn ($id): int => (int) $id)->all();

            $todayTimetable = TimetableEntry::query()
                ->with(['allocation.subject:id,code,name', 'faculty.user:id,name', 'period', 'room:id,name', 'batch:id,name'])
                ->where('division_id', $student->division_id)
                ->on(today())
                ->get()
                ->filter(fn (TimetableEntry $entry): bool => $entry->batch_id === null || in_array($entry->batch_id, $batchIds, true))
                ->sortBy(fn (TimetableEntry $entry): string => $entry->period->start_time)
                ->values();
        }

        $recentNotices = Notice::query()
            ->visibleTo($viewer)
            ->live()
            ->ordered()
            ->with('creator:id,name')
            ->limit(5)
            ->get();

        return [
            'student' => $student,
            'yearId' => $yearId,
            'dayBlocker' => $dayBlocker,
            'kpis' => [
                'attendancePercent' => $overallAttendance,
                'attendanceMinPercent' => $minPercent,
                'attendanceAlert' => $overallAttendance !== null && $overallAttendance < $minPercent,
                'overdueAssignmentsCount' => $overdueAssignmentsCount,
                'openAssignmentsCount' => $openAssignments->count(),
                'feeDuePaise' => $feeDuePaise,
                'feeDueFormatted' => Money::ofPaise($feeDuePaise)->format(),
                'latestSgpa' => $latestResult?->sgpa,
                'latestCgpa' => $latestCgpa !== null ? (string) $latestCgpa : null,
            ],
            'charts' => [
                'subjectAttendance' => [
                    'type' => 'bar',
                    'title' => 'Subject attendance %',
                    'suggestedMax' => 100,
                    'labels' => $attLabels,
                    'datasets' => [[
                        'label' => 'Attendance %',
                        'data' => $attPercents,
                        'backgroundColor' => '#4f46e5',
                        'borderRadius' => 6,
                    ]],
                ],
                'sgpaTrend' => [
                    'type' => 'line',
                    'title' => 'Semester SGPA trend',
                    'suggestedMax' => 10,
                    'labels' => $sgpaLabels,
                    'datasets' => [[
                        'label' => 'SGPA',
                        'data' => $sgpaData,
                        'borderColor' => '#10b981',
                        'backgroundColor' => 'rgba(16, 185, 129, 0.15)',
                        'fill' => true,
                        'tension' => 0.3,
                    ]],
                ],
            ],
            'todayTimetable' => $todayTimetable,
            'openAssignments' => $openAssignments,
            'recentNotices' => $recentNotices,
        ];
    }

    /** @return Collection<int, Student> */
    public function childrenForParent(User $parent): Collection
    {
        return Student::query()
            ->whereHas('guardians', fn ($g) => $g->where('guardians.user_id', $parent->getKey()))
            ->with(['user:id,name', 'course:id,code,name', 'currentSemester:id,number,name', 'division:id,name'])
            ->orderBy('enrollment_no')
            ->get();
    }
}
