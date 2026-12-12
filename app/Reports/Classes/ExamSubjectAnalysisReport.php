<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\Division;
use App\Models\Exam;
use App\Models\User;
use App\Services\Exams\ResultReportService;

final class ExamSubjectAnalysisReport extends AbstractReport
{
    public function __construct(private readonly ResultReportService $results) {}

    public function key(): string
    {
        return 'exams.subject-analysis';
    }

    public function title(): string
    {
        return 'Subject-wise Result Analysis';
    }

    public function description(): string
    {
        return 'Appeared, absent, pass percentage, average, highest score, and grade counts per subject.';
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Exams;
    }

    public function legacyRoute(): string
    {
        return 'results.reports';
    }

    protected function permits(User $user): bool
    {
        return $user->can('exams.manage');
    }

    public function filterSchema(User $actor): array
    {
        $exams = $this->examOptions($actor);
        $firstExamId = array_key_first($exams);

        return [
            'exam_id' => ['type' => 'select', 'label' => 'Exam', 'options' => $exams, 'default' => $firstExamId !== null ? (string) $firstExamId : ''],
            'division_id' => ['type' => 'select', 'label' => 'Division', 'options' => $this->divisionOptions($actor, $this->defaultYearId()), 'placeholder' => 'All divisions'],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $examId = $this->intFilter($filters['exam_id'] ?? null);
        $baseQuery = Exam::query()->visibleTo($actor)->whereIn('type', ['external', 'supplementary']);
        $exam = $examId !== null
            ? (clone $baseQuery)->find($examId)
            : (clone $baseQuery)->orderByDesc('start_date')->first();

        if ($exam === null) {
            return [
                'headings' => ['Code', 'Subject', 'Max', 'Appeared', 'Absent', 'Passed', 'Pass %', 'Average', 'Highest', 'Grades'],
                'rows' => [],
            ];
        }

        $divisionId = $this->intFilter($filters['division_id'] ?? null);

        if ($divisionId !== null && ! Division::query()
            ->whereKey($divisionId)
            ->where('academic_year_id', $exam->academic_year_id)
            ->where('semester_id', $exam->semester_id)
            ->exists()) {
            $divisionId = null;
        }

        $data = $this->results->subjectAnalysis($exam, $divisionId);
        $rows = [];

        foreach ($data['rows'] as $row) {
            $gradeSummary = collect($row['grades'])
                ->map(fn (int $c, string $g): string => "{$g}:{$c}")
                ->implode(', ');

            $rows[] = [
                $row['code'],
                $row['name'],
                $row['max_total'],
                $row['appeared'],
                $row['absent'],
                $row['passed'],
                $row['pass_percent'] !== null ? $row['pass_percent'].'%' : '—',
                $row['average'] ?? '—',
                $row['highest'] ?? '—',
                $gradeSummary,
            ];
        }

        return [
            'headings' => ['Code', 'Subject', 'Max', 'Appeared', 'Absent', 'Passed', 'Pass %', 'Average', 'Highest', 'Grades'],
            'rows' => $rows,
            'summary' => [
                'Exam' => $exam->name,
                'Status' => $data['provisional'] ? 'Provisional' : 'Published',
            ],
        ];
    }
}
