<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Admissions\AdmissionReportService;

final class AdmissionFunnelReport extends AbstractReport
{
    public function __construct(private readonly AdmissionReportService $admissions) {}

    public function key(): string
    {
        return 'admissions.funnel';
    }

    public function title(): string
    {
        return 'Admission Funnel';
    }

    public function description(): string
    {
        return 'Application counts across review stages per course with approval conversion rate.';
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Admissions;
    }

    protected function permits(User $user): bool
    {
        return $user->can('admissions.approve');
    }

    public function filterSchema(User $actor): array
    {
        $yearId = $this->defaultYearId();

        return [
            'academic_year_id' => ['type' => 'select', 'label' => 'Academic year', 'options' => $this->yearOptions(), 'default' => $yearId !== null ? (string) $yearId : ''],
            'course_id' => ['type' => 'select', 'label' => 'Course', 'options' => $this->courseOptions(), 'placeholder' => 'All courses'],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $yearId = $this->intFilter($filters['academic_year_id'] ?? null) ?? $this->defaultYearId() ?? 0;
        $courseId = $this->intFilter($filters['course_id'] ?? null);
        $data = $this->admissions->funnel($yearId, $courseId);
        $rows = [];

        foreach ($data['rows'] as $row) {
            $rows[] = [
                $row['course_code'].' — '.$row['course_name'],
                $row['submitted'],
                $row['under_review'],
                $row['documents_pending'],
                $row['waitlisted'],
                $row['approved'],
                $row['rejected'],
                $row['total'],
                number_format($row['conversion_percent'], 1).'%',
            ];
        }

        $t = $data['totals'];

        return [
            'headings' => ['Course', 'Submitted', 'Under Review', 'Docs Pending', 'Waitlisted', 'Approved', 'Rejected', 'Total', 'Conversion %'],
            'rows' => $rows,
            'summary' => [
                'Applications' => (string) $t['total'],
                'Approved' => (string) $t['approved'],
                'Conversion' => number_format($t['conversion_percent'], 1).'%',
            ],
        ];
    }
}
