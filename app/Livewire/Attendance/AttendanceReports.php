<?php

declare(strict_types=1);

namespace App\Livewire\Attendance;

use App\Enums\RoleName;
use App\Models\Division;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Attendance\AttendanceReportService;
use App\Support\AcademicContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Attendance reports (Module 7 / 12): division sheet (students × subjects),
 * shortage list (below the minimum, and the warning band), and faculty
 * marking compliance. HOD sees own department; faculty only the division
 * sheet of divisions they teach.
 */
final class AttendanceReports extends Component
{
    public const TABS = ['division', 'shortage', 'compliance'];

    #[Url]
    public string $tab = 'division';

    #[Url]
    public string $division_id = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        abort_unless($this->actor()->canAny(['attendance.override', 'attendance.mark']), 403);

        if (! in_array($this->tab, $this->tabs(), true)) {
            $this->tab = 'division';
        }

        $this->from = $this->from !== '' ? $this->from : today()->startOfMonth()->toDateString();
        $this->to = $this->to !== '' ? $this->to : today()->toDateString();
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    private function isAdmin(): bool
    {
        return $this->actor()->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
    }

    /** @return list<string> */
    private function tabs(): array
    {
        return $this->actor()->can('attendance.override') ? self::TABS : ['division'];
    }

    /** @return list<int>|null null = all departments */
    private function departmentIds(): ?array
    {
        return $this->isAdmin() ? null : TimetablePolicy::hodDepartmentIds($this->actor());
    }

    /** @return array<int, string> */
    private function divisionOptions(?int $yearId): array
    {
        $options = Division::options($yearId);

        if ($this->isAdmin()) {
            return $options;
        }

        $departments = TimetablePolicy::hodDepartmentIds($this->actor());
        $facultyId = $this->actor()->faculty()->value('id');
        $allowed = Division::query()->whereIn('id', array_keys($options))
            ->where(fn ($q) => $q->whereHas('course', fn ($c) => $c->whereIn('department_id', $departments))
                ->orWhereIn('id', SubjectAllocation::query()->where('faculty_id', $facultyId)->select('division_id')))
            ->pluck('id')->all();

        return array_intersect_key($options, array_flip($allowed));
    }

    private function date(string $value, Carbon $fallback): Carbon
    {
        try {
            return $value === '' ? $fallback : Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function render(AttendanceReportService $reports, AcademicContext $context): View
    {
        $from = $this->date($this->from, today()->startOfMonth());
        $to = $this->date($this->to, today());
        $divisions = $this->divisionOptions($context->yearId());
        $divisionId = isset($divisions[(int) $this->division_id]) ? (int) $this->division_id : null;
        $data = [];

        if ($this->tab === 'division' && $divisionId !== null) {
            $data['sheet'] = $reports->forDivision(Division::query()->findOrFail($divisionId), $from, $to);
        }

        if ($this->tab === 'shortage') {
            $rows = $reports->shortages($this->departmentIds(), $divisionId, $from, $to);
            $data['shortages'] = $rows;
            $data['students'] = Student::query()->with(['user:id,name', 'division.course:id,code', 'division.semester:id,number'])->whereIn('id', $rows->pluck('student_id'))->get()->keyBy('id');
            $data['subjects'] = Subject::query()->whereIn('id', $rows->pluck('subject_id'))->get(['id', 'code', 'name'])->keyBy('id');
        }

        if ($this->tab === 'compliance') {
            $data['compliance'] = $reports->compliance($from, $to, $this->departmentIds());
        }

        return view('livewire.attendance.reports', [
            'tabs' => $this->tabs(),
            'divisions' => $divisions,
            'minimum' => (float) setting('attendance.min_percent', 75),
            'buffer' => (float) setting('attendance.warn_buffer', 5),
            'reports' => $reports,
            ...$data,
        ])->title('Attendance reports');
    }
}
