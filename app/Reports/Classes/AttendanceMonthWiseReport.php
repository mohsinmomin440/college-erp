<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Attendance\AttendanceReportService;

final class AttendanceMonthWiseReport extends AbstractReport
{
    public function __construct(private readonly AttendanceReportService $attendance) {}

    public function key(): string
    {
        return 'attendance.month-wise';
    }

    public function title(): string
    {
        return 'Month-wise Attendance Trend';
    }

    public function description(): string
    {
        return 'Monthly lecture volume and overall attendance percentage across the academic year.';
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Attendance;
    }

    protected function permits(User $user): bool
    {
        return $user->canAny(['attendance.override', 'attendance.mark']);
    }

    public function filterSchema(User $actor): array
    {
        $yearId = $this->defaultYearId();

        return [
            'academic_year_id' => ['type' => 'select', 'label' => 'Academic year', 'options' => $this->yearOptions(), 'default' => $yearId !== null ? (string) $yearId : ''],
            'division_id' => ['type' => 'select', 'label' => 'Division', 'options' => $this->divisionOptions($actor, $yearId), 'placeholder' => 'All divisions'],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $yearId = $this->intFilter($filters['academic_year_id'] ?? null) ?? $this->defaultYearId() ?? 0;
        $divisionId = $this->intFilter($filters['division_id'] ?? null);
        $allowedDivs = $this->divisionOptions($actor, $yearId);

        if ($divisionId !== null && ! isset($allowedDivs[$divisionId])) {
            $divisionId = null;
        }

        $deptIds = $this->isAdmin($actor)
            ? null
            : ($actor->can('attendance.override') ? TimetablePolicy::hodDepartmentIds($actor) : null);
        $facultyId = (! $this->isAdmin($actor) && ! $actor->can('attendance.override'))
            ? ($actor->faculty()->value('id') ?? 0)
            : null;

        $data = $this->attendance->monthWise($yearId, $deptIds, $facultyId, $divisionId);
        $rows = [];

        foreach ($data as $row) {
            $rows[] = [
                $row['month_label'],
                $row['sessions_held'],
                $row['attended'],
                $row['total_marks'],
                $row['percent'] !== null ? number_format($row['percent'], 2).'%' : '—',
            ];
        }

        return [
            'headings' => ['Month', 'Lectures Held', 'Present Marks', 'Total Marks', 'Attendance %'],
            'rows' => $rows,
            'summary' => [
                'Months' => (string) count($rows),
            ],
        ];
    }
}
