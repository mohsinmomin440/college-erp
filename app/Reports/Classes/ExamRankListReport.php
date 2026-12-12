<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\Division;
use App\Models\Exam;
use App\Models\User;
use App\Services\Exams\ResultReportService;

final class ExamRankListReport extends AbstractReport
{
    public function __construct(private readonly ResultReportService $results) {}

    public function key(): string
    {
        return 'exams.rank-list';
    }

    public function title(): string
    {
        return 'Exam Rank List & Toppers';
    }

    public function description(): string
    {
        return 'Pass-list ranking ordered by SGPA, percentage, and enrollment number (ties share rank).';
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
                'headings' => ['Rank', 'Enrollment', 'Student', 'Division', 'Marks', 'Percentage', 'SGPA'],
                'rows' => [],
                'summary' => ['Exam' => 'None available'],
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

        $data = $this->results->rankList($exam, $divisionId);
        $rows = [];

        foreach ($data['rows'] as $row) {
            $rows[] = [
                $row['rank'],
                $row['enrollment_no'],
                $row['name'],
                $row['division'],
                $row['total_marks'].' / '.$row['max_marks'],
                $row['percentage'].'%',
                $row['sgpa'],
            ];
        }

        return [
            'headings' => ['Rank', 'Enrollment', 'Student', 'Division', 'Marks', 'Percentage', 'SGPA'],
            'rows' => $rows,
            'summary' => [
                'Exam' => $exam->name,
                'Status' => $data['provisional'] ? 'Provisional' : 'Published',
                'Toppers / Passed' => (string) count($rows),
            ],
        ];
    }
}
