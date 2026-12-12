<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Exams\ResultReportService;

final class ExamCgpaDistributionReport extends AbstractReport
{
    public function __construct(private readonly ResultReportService $results) {}

    public function key(): string
    {
        return 'exams.cgpa-distribution';
    }

    public function title(): string
    {
        return 'CGPA Distribution';
    }

    public function description(): string
    {
        return 'Published student CGPA histogram across performance bands.';
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Exams;
    }

    protected function permits(User $user): bool
    {
        return $user->can('exams.manage');
    }

    public function filterSchema(User $actor): array
    {
        $yearId = $this->defaultYearId();
        $depts = $this->departmentScope($actor);

        return [
            'academic_year_id' => ['type' => 'select', 'label' => 'Academic year', 'options' => $this->yearOptions(), 'default' => $yearId !== null ? (string) $yearId : ''],
            'course_id' => ['type' => 'select', 'label' => 'Course', 'options' => $this->courseOptions($depts), 'placeholder' => 'All courses'],
            'exam_id' => ['type' => 'select', 'label' => 'Specific exam', 'options' => $this->examOptions($actor), 'placeholder' => 'Latest published per student'],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $yearId = $this->intFilter($filters['academic_year_id'] ?? null) ?? $this->defaultYearId();
        $courseId = $this->intFilter($filters['course_id'] ?? null);
        $examId = $this->intFilter($filters['exam_id'] ?? null);

        $depts = $this->departmentScope($actor);
        $allowedCourses = $this->courseOptions($depts);

        if ($courseId !== null && ! isset($allowedCourses[$courseId])) {
            $courseId = null;
        }

        $allowedExams = $this->examOptions($actor);

        if ($examId !== null && ! isset($allowedExams[$examId])) {
            $examId = null;
        }

        $data = $this->results->cgpaDistribution($yearId, $courseId, $depts, $examId);
        $rows = [];

        foreach ($data['buckets'] as $bucket) {
            $rows[] = [
                $bucket['label'],
                $bucket['count'],
                number_format($bucket['percent'], 1).'%',
            ];
        }

        return [
            'headings' => ['CGPA Band', 'Students', 'Share %'],
            'rows' => $rows,
            'summary' => [
                'Students evaluated' => (string) $data['total'],
                'Mean CGPA' => $data['average_cgpa'] ?? '—',
            ],
        ];
    }
}
