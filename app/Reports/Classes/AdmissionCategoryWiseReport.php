<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Admissions\AdmissionReportService;

final class AdmissionCategoryWiseReport extends AbstractReport
{
    public function __construct(private readonly AdmissionReportService $admissions) {}

    public function key(): string
    {
        return 'admissions.category-wise';
    }

    public function title(): string
    {
        return 'Category-wise Admissions';
    }

    public function description(): string
    {
        return 'Admission counts grouped by reservation category across courses.';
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
            'approved_only' => ['type' => 'checkbox', 'label' => 'Approved admissions only', 'default' => false],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $yearId = $this->intFilter($filters['academic_year_id'] ?? null) ?? $this->defaultYearId() ?? 0;
        $courseId = $this->intFilter($filters['course_id'] ?? null);
        $approvedOnly = filter_var($filters['approved_only'] ?? false, FILTER_VALIDATE_BOOL);

        $data = $this->admissions->categoryWise($yearId, $courseId, $approvedOnly);
        $rows = [];

        foreach ($data['rows'] as $row) {
            $rows[] = [
                $row['course_code'].' — '.$row['course_name'],
                $row['general'],
                $row['obc'],
                $row['sc'],
                $row['st'],
                $row['ews'],
                $row['total'],
            ];
        }

        return [
            'headings' => ['Course', 'General', 'OBC', 'SC', 'ST', 'EWS', 'Total'],
            'rows' => $rows,
            'summary' => [
                'Scope' => $approvedOnly ? 'Approved only' : 'All applicants',
                'Total' => (string) $data['totals']['total'],
            ],
        ];
    }
}
