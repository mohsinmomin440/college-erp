<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\ExamStatus;
use App\Enums\ResultStatus;
use App\Enums\StudentStatus;
use App\Models\Exam;
use App\Models\Result;
use App\Models\ResultSubject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Exam result analytics (Module 11, §5.3):
 * - Rank list / toppers (Pass rows only, SGPA desc → % desc → enrollment asc, ties share rank 1, 1, 3)
 * - Subject-wise analysis (appeared, absent, passed, pass %, average, highest, grade distribution)
 */
final class ResultReportService
{
    /**
     * @return array{provisional: bool, rows: list<array{rank: int, result: Result, enrollment_no: string, name: string, division: string, total_marks: string, max_marks: int, percentage: string, sgpa: string}>}
     */
    public function rankList(Exam $exam, ?int $divisionId = null): array
    {
        $results = Result::query()
            ->with(['student.user:id,name', 'student.enrollments' => fn ($q) => $q->where('academic_year_id', $exam->academic_year_id)->where('semester_id', $exam->semester_id)->with('division:id,name')])
            ->where('exam_id', $exam->id)
            ->where('result_status', ResultStatus::Pass)
            ->when($divisionId !== null, fn ($q) => $q->whereHas('student.enrollments', fn ($e) => $e
                ->where('academic_year_id', $exam->academic_year_id)
                ->where('semester_id', $exam->semester_id)
                ->where('division_id', $divisionId)))
            ->join('students', 'students.id', '=', 'results.student_id')
            ->orderByDesc('results.sgpa')
            ->orderByDesc('results.percentage')
            ->orderBy('students.enrollment_no')
            ->select('results.*')
            ->get();

        $rows = [];
        $position = 0;
        $currentRank = 0;
        $prevKey = null;

        foreach ($results as $result) {
            $position++;
            $key = ($result->sgpa ?? '0.00').'|'.$result->percentage;

            if ($key !== $prevKey) {
                $currentRank = $position;
                $prevKey = $key;
            }

            $enrollment = $result->student->enrollments->first();

            $rows[] = [
                'rank' => $currentRank,
                'result' => $result,
                'enrollment_no' => $result->student->enrollment_no,
                'name' => $result->student->user->name,
                'division' => $enrollment?->division->name ?? '—',
                'total_marks' => $result->total_marks,
                'max_marks' => $result->max_marks,
                'percentage' => $result->percentage,
                'sgpa' => $result->sgpa ?? '—',
            ];
        }

        return [
            'provisional' => $exam->status !== ExamStatus::Published,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{provisional: bool, rows: list<array{subject_id: int, code: string, name: string, max_total: int, appeared: int, absent: int, passed: int, pass_percent: string|null, average: string|null, highest: string|null, grades: array<string, int>}>}
     */
    public function subjectAnalysis(Exam $exam, ?int $divisionId = null): array
    {
        $schedules = $exam->schedules()->with('subject:id,code,name,internal_max,external_max')->get();

        $subjectsData = ResultSubject::query()
            ->whereHas('result', function ($q) use ($exam, $divisionId): void {
                $q->where('exam_id', $exam->id)
                    ->when($divisionId !== null, fn ($r) => $r->whereHas('student.enrollments', fn ($e) => $e
                        ->where('academic_year_id', $exam->academic_year_id)
                        ->where('semester_id', $exam->semester_id)
                        ->where('division_id', $divisionId)));
            })
            ->get()
            ->groupBy('subject_id');

        $rows = [];

        foreach ($schedules as $schedule) {
            $subject = $schedule->subject;
            /** @var Collection<int, ResultSubject> $items */
            $items = $subjectsData->get($subject->id, collect());

            $absent = $items->where('is_absent', true)->count();
            $presentItems = $items->where('is_absent', false);
            $appeared = $presentItems->count();
            $passed = $presentItems->where('is_pass', true)->count();

            $totalH = 0;
            $highestH = null;
            $grades = [];

            foreach ($items as $item) {
                $grades[$item->grade] = ($grades[$item->grade] ?? 0) + 1;

                if (! $item->is_absent) {
                    $h = GradeCalculator::toHundredths($item->total);
                    $totalH += $h;

                    if ($highestH === null || $h > $highestH) {
                        $highestH = $h;
                    }
                }
            }

            $rows[] = [
                'subject_id' => $subject->id,
                'code' => $subject->code,
                'name' => $subject->name,
                'max_total' => $subject->maxMarks(),
                'appeared' => $appeared,
                'absent' => $absent,
                'passed' => $passed,
                'pass_percent' => $appeared > 0 ? GradeCalculator::formatHundredths(GradeCalculator::roundHalfUp($passed * 10000, $appeared)) : null,
                'average' => $appeared > 0 ? GradeCalculator::formatHundredths(GradeCalculator::roundHalfUp($totalH, $appeared)) : null,
                'highest' => $highestH !== null ? GradeCalculator::formatHundredths($highestH) : null,
                'grades' => $grades,
            ];
        }

        return [
            'provisional' => $exam->status !== ExamStatus::Published,
            'rows' => $rows,
        ];
    }

    /**
     * CGPA distribution across published exams (uses latest published snapshot per student
     * when $examId is null so multi-semester students are counted once, Phase 6D §6.1).
     *
     * @param  list<int>|null  $departmentIds
     * @return array{total: int, average_cgpa: ?string, buckets: list<array{band: string, label: string, min_h: int, max_h: int, count: int, percent: float}>}
     */
    public function cgpaDistribution(
        ?int $academicYearId = null,
        ?int $courseId = null,
        ?array $departmentIds = null,
        ?int $examId = null,
    ): array {
        $bands = [
            ['band' => '9.00-10.00', 'label' => '9.00 – 10.00 (Outstanding)', 'min_h' => 900, 'max_h' => 1000, 'count' => 0, 'percent' => 0.0],
            ['band' => '8.00-8.99', 'label' => '8.00 – 8.99 (Distinction)', 'min_h' => 800, 'max_h' => 899, 'count' => 0, 'percent' => 0.0],
            ['band' => '7.00-7.99', 'label' => '7.00 – 7.99 (First Class)', 'min_h' => 700, 'max_h' => 799, 'count' => 0, 'percent' => 0.0],
            ['band' => '6.00-6.99', 'label' => '6.00 – 6.99 (Higher Second)', 'min_h' => 600, 'max_h' => 699, 'count' => 0, 'percent' => 0.0],
            ['band' => '5.00-5.99', 'label' => '5.00 – 5.99 (Second Class)', 'min_h' => 500, 'max_h' => 599, 'count' => 0, 'percent' => 0.0],
            ['band' => '4.00-4.99', 'label' => '4.00 – 4.99 (Pass)', 'min_h' => 400, 'max_h' => 499, 'count' => 0, 'percent' => 0.0],
            ['band' => '<4.00', 'label' => '< 4.00 (Below Pass)', 'min_h' => 0, 'max_h' => 399, 'count' => 0, 'percent' => 0.0],
        ];

        if ($departmentIds === []) {
            return ['total' => 0, 'average_cgpa' => null, 'buckets' => $bands];
        }

        $raw = DB::table('cgpa_snapshots as cs')
            ->join('exams as e', 'e.id', '=', 'cs.exam_id')
            ->join('students as st', 'st.id', '=', 'cs.student_id')
            ->join('courses as c', 'c.id', '=', 'st.course_id')
            ->join('semesters as sem', 'sem.id', '=', 'cs.semester_id')
            ->where('e.status', ExamStatus::Published->value)
            ->whereNotNull('cs.cgpa')
            ->whereNull('st.deleted_at')
            ->whereNotIn('st.status', [StudentStatus::Dropped->value, StudentStatus::TcIssued->value])
            ->when($examId !== null, fn ($q) => $q->where('cs.exam_id', $examId))
            ->when($examId === null && $academicYearId !== null, fn ($q) => $q->where('e.academic_year_id', $academicYearId))
            ->when($courseId !== null, fn ($q) => $q->where('st.course_id', $courseId))
            ->when($departmentIds !== null, fn ($q) => $q->whereIn('c.department_id', $departmentIds))
            ->orderByDesc('sem.number')
            ->orderByDesc('cs.id')
            ->get(['cs.student_id', 'cs.cgpa']);

        /** @var array<int, int> $perStudentH */
        $perStudentH = [];

        foreach ($raw as $row) {
            $sid = (int) $row->student_id;

            if ($examId === null && isset($perStudentH[$sid])) {
                continue;
            }

            $perStudentH[$sid] = GradeCalculator::toHundredths((string) $row->cgpa);
        }

        $total = count($perStudentH);

        if ($total === 0) {
            return ['total' => 0, 'average_cgpa' => null, 'buckets' => $bands];
        }

        $sumH = 0;

        foreach ($perStudentH as $cgpaH) {
            $sumH += $cgpaH;

            foreach ($bands as $i => $b) {
                if ($cgpaH >= $b['min_h'] && $cgpaH <= $b['max_h']) {
                    $bands[$i]['count']++;

                    break;
                }
            }
        }

        foreach ($bands as $i => $b) {
            $bands[$i]['percent'] = round(($b['count'] / $total) * 100, 1);
        }

        return [
            'total' => $total,
            'average_cgpa' => GradeCalculator::formatHundredths(GradeCalculator::roundHalfUp($sumH, $total)),
            'buckets' => $bands,
        ];
    }
}
