<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\ExamStatus;
use App\Enums\ResultStatus;
use App\Models\Exam;
use App\Models\Result;
use App\Models\ResultSubject;
use Illuminate\Support\Collection;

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
}
