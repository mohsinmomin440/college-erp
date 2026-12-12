<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Enums\RiskLevel;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\Reports\RiskReportService;

final class AtRiskStudentsReport extends AbstractReport
{
    public function __construct(private readonly RiskReportService $risk) {}

    public function key(): string
    {
        return 'analytics.at-risk';
    }

    public function title(): string
    {
        return 'At-Risk Students';
    }

    public function description(): string
    {
        return 'Students flagged by weighted attendance, failed subjects, overdue fees (>30d), and pending assignments.';
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Analytics;
    }

    public function legacyRoute(): string
    {
        return 'reports.at-risk';
    }

    protected function permits(User $user): bool
    {
        return $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value, RoleName::Hod->value])
            || $user->can('attendance.override');
    }

    public function filterSchema(User $actor): array
    {
        $depts = $this->departmentScope($actor);

        return [
            'course_id' => ['type' => 'select', 'label' => 'Course', 'options' => $this->courseOptions($depts), 'placeholder' => 'All courses'],
            'division_id' => ['type' => 'select', 'label' => 'Division', 'options' => $this->divisionOptions($actor, $this->defaultYearId()), 'placeholder' => 'All divisions'],
            'level' => ['type' => 'select', 'label' => 'Risk band', 'options' => RiskLevel::options(), 'placeholder' => 'All risk bands'],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $depts = $this->departmentScope($actor);
        $courseId = $this->intFilter($filters['course_id'] ?? null);
        $divisionId = $this->intFilter($filters['division_id'] ?? null);
        $allowedCourses = $this->courseOptions($depts);

        if ($courseId !== null && ! isset($allowedCourses[$courseId])) {
            $courseId = null;
        }

        $allowedDivs = $this->divisionOptions($actor, $this->defaultYearId());

        if ($divisionId !== null && ! isset($allowedDivs[$divisionId])) {
            $divisionId = null;
        }

        $levelStr = trim((string) ($filters['level'] ?? ''));
        $level = $levelStr !== '' ? RiskLevel::tryFrom($levelStr) : null;

        $data = $this->risk->evaluate($depts, $courseId, $divisionId, $level);
        $rows = [];

        foreach ($data['rows'] as $row) {
            $rows[] = [
                $row['enrollment_no'],
                $row['name'],
                $row['course_code'].' Sem '.$row['semester_number'].' · '.$row['division_name'],
                $row['attendance_percent'] !== null ? number_format($row['attendance_percent'], 1).'%' : '—',
                $row['failed_subjects'],
                $row['max_fee_overdue_days'] > 0 ? $row['max_fee_overdue_days'].'d' : '0',
                $row['pending_assignments'],
                $row['score'],
                $row['level']->label(),
                implode('; ', $row['drivers']),
            ];
        }

        return [
            'headings' => ['Enrollment', 'Student', 'Class', 'Attendance', 'Failed', 'Fee Overdue', 'Pending Tasks', 'Score', 'Risk Band', 'Risk Drivers'],
            'rows' => $rows,
            'summary' => [
                'Students evaluated' => (string) $data['counts']['total'],
                'High risk' => (string) $data['counts']['high'],
                'Medium risk' => (string) $data['counts']['medium'],
                'Low risk' => (string) $data['counts']['low'],
            ],
        ];
    }
}
