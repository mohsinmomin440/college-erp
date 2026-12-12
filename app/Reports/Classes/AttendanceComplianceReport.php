<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Attendance\AttendanceReportService;

final class AttendanceComplianceReport extends AbstractReport
{
    public function __construct(private readonly AttendanceReportService $attendance) {}

    public function key(): string
    {
        return 'attendance.compliance';
    }

    public function title(): string
    {
        return 'Faculty Marking Compliance';
    }

    public function description(): string
    {
        return 'Timetabled lectures vs submitted attendance rolls per faculty member.';
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Attendance;
    }

    public function legacyRoute(): string
    {
        return 'attendance.reports';
    }

    protected function permits(User $user): bool
    {
        return $user->can('attendance.override');
    }

    public function filterSchema(User $actor): array
    {
        return [
            'from' => ['type' => 'date', 'label' => 'From date', 'default' => today()->startOfMonth()->toDateString()],
            'to' => ['type' => 'date', 'label' => 'To date', 'default' => today()->toDateString()],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $from = $this->parseDate($filters['from'] ?? null, today()->startOfMonth());
        $to = $this->parseDate($filters['to'] ?? null, today());
        $list = $this->attendance->compliance($from, $to, $this->departmentScope($actor));

        $rows = [];

        foreach ($list as $item) {
            $faculty = $item['faculty'];
            $rows[] = [
                $faculty->employee_code,
                $faculty->user->name,
                $item['scheduled'],
                $item['submitted'],
                $item['percent'] !== null ? number_format($item['percent'], 2).'%' : '—',
            ];
        }

        return [
            'headings' => ['Employee Code', 'Faculty', 'Scheduled', 'Submitted', 'Compliance %'],
            'rows' => $rows,
            'summary' => [
                'Faculty count' => (string) count($rows),
                'Period' => $from->format('d-m-Y').' to '.$to->format('d-m-Y'),
            ],
        ];
    }
}
