<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\Attendance\AttendanceReportService;

final class AttendanceShortageReport extends AbstractReport
{
    public function __construct(private readonly AttendanceReportService $attendance) {}

    public function key(): string
    {
        return 'attendance.shortages';
    }

    public function title(): string
    {
        return 'Attendance Shortage & Warning';
    }

    public function description(): string
    {
        return 'Active students currently below the minimum attendance percentage or within the warning buffer.';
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
        $yearId = $this->defaultYearId();

        return [
            'division_id' => ['type' => 'select', 'label' => 'Division', 'options' => $this->divisionOptions($actor, $yearId), 'placeholder' => 'All divisions'],
            'from' => ['type' => 'date', 'label' => 'From date', 'default' => today()->startOfMonth()->toDateString()],
            'to' => ['type' => 'date', 'label' => 'To date', 'default' => today()->toDateString()],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $divisionId = $this->intFilter($filters['division_id'] ?? null);
        $allowedDivs = $this->divisionOptions($actor, $this->defaultYearId());

        if ($divisionId !== null && ! isset($allowedDivs[$divisionId])) {
            $divisionId = null;
        }

        $from = $this->parseDate($filters['from'] ?? null, today()->startOfMonth());
        $to = $this->parseDate($filters['to'] ?? null, today());
        $shortages = $this->attendance->shortages($this->departmentScope($actor), $divisionId, $from, $to);

        $students = Student::query()
            ->with(['user:id,name', 'division.course:id,code', 'division.semester:id,number'])
            ->whereIn('id', $shortages->pluck('student_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $subjects = Subject::query()
            ->whereIn('id', $shortages->pluck('subject_id')->unique()->all())
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $rows = [];

        foreach ($shortages as $r) {
            $student = $students->get($r['student_id']);
            $subject = $subjects->get($r['subject_id']);

            if ($student === null || $subject === null) {
                continue;
            }

            $rows[] = [
                $student->enrollment_no,
                $student->user->name,
                $student->division !== null ? $student->division->label() : '—',
                $subject->label(),
                $r['attended'].' / '.$r['held'],
                number_format($r['percent'], 2).'%',
                ucfirst($r['band']),
            ];
        }

        return [
            'headings' => ['Enrollment', 'Student', 'Division', 'Subject', 'Attended / Held', '%', 'Band'],
            'rows' => $rows,
            'summary' => [
                'Flagged entries' => (string) count($rows),
            ],
        ];
    }
}
