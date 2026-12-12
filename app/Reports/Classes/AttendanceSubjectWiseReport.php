<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Attendance\AttendanceReportService;

final class AttendanceSubjectWiseReport extends AbstractReport
{
    public function __construct(private readonly AttendanceReportService $attendance) {}

    public function key(): string
    {
        return 'attendance.subject-wise';
    }

    public function title(): string
    {
        return 'Subject-wise Attendance';
    }

    public function description(): string
    {
        return 'Submitted lectures, roll counts, and average attendance per subject & division.';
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
            'from' => ['type' => 'date', 'label' => 'From date', 'default' => today()->startOfMonth()->toDateString()],
            'to' => ['type' => 'date', 'label' => 'To date', 'default' => today()->toDateString()],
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

        $from = $this->parseDate($filters['from'] ?? null, today()->startOfMonth());
        $to = $this->parseDate($filters['to'] ?? null, today());

        $data = $this->attendance->subjectWise($yearId, $deptIds, $facultyId, $divisionId, $from, $to);

        $rows = [];

        foreach ($data as $row) {
            $rows[] = [
                $row['subject_code'],
                $row['subject_name'],
                $row['division_label'],
                $row['faculty_name'],
                $row['sessions_held'],
                $row['attended'].' / '.$row['total_marks'],
                $row['percent'] !== null ? number_format($row['percent'], 2).'%' : '—',
            ];
        }

        return [
            'headings' => ['Code', 'Subject', 'Division', 'Faculty', 'Lectures', 'Attended / Roll', 'Attendance %'],
            'rows' => $rows,
            'summary' => [
                'Subjects' => (string) count($rows),
                'Period' => $from->format('d-m-Y').' to '.$to->format('d-m-Y'),
            ],
        ];
    }
}
