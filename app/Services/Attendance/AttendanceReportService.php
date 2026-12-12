<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\StudentStatus;
use App\Models\AttendanceSession;
use App\Models\Division;
use App\Models\Faculty;
use App\Models\Holiday;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TimetableEntry;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Attendance figures (Module 7 / Module 12), all through AttendanceCalculator.
 * "Held" is counted from the student's own records: a student is counted only
 * for sessions taken while they were on that class list, so a change of
 * division mid-semester keeps both histories correct.
 */
final class AttendanceReportService
{
    private AttendanceCalculator $calculator;

    public function __construct(?AttendanceCalculator $calculator = null)
    {
        $this->calculator = $calculator ?? AttendanceCalculator::fromSettings();
    }

    /**
     * Subject-wise and overall % of one student.
     *
     * @return array{subjects: list<array{subject_id: int, code: string, name: string, held: int, attended: int, percent: float|null, band: string}>, overall: array{held: int, attended: int, percent: float|null, band: string}}
     */
    public function forStudent(Student $student, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?int $academicYearId = null): array
    {
        $rows = $this->counts(
            fn (QueryBuilder $q) => $q->where('r.student_id', $student->id)
                ->when($academicYearId !== null, fn (QueryBuilder $w) => $w->where('a.academic_year_id', $academicYearId)),
            $from,
            $to,
        );
        $subjects = Subject::query()->whereIn('id', $rows->pluck('subject_id'))->get(['id', 'code', 'name'])->keyBy('id');
        $total = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0];
        $list = [];

        foreach ($rows as $row) {
            $summary = $this->calculator->summarize($this->toCounts($row));
            $subject = $subjects->get($row->subject_id);
            $list[] = ['subject_id' => (int) $row->subject_id, 'code' => (string) $subject?->code, 'name' => (string) $subject?->name, ...$summary, 'band' => $this->band($summary['percent'])];

            foreach ($total as $key => $value) {
                $total[$key] = $value + (int) $row->{$key};
            }
        }

        usort($list, fn (array $a, array $b): int => strcmp($a['code'], $b['code']));
        $overall = $this->calculator->summarize($total);

        return ['subjects' => $list, 'overall' => [...$overall, 'band' => $this->band($overall['percent'])]];
    }

    /**
     * Students × subjects of a division (current members), with overall %.
     *
     * @return array{subjects: Collection<int, Subject>, students: list<array{student: Student, cells: array<int, float|null>, overall: float|null, band: string}>}
     */
    public function forDivision(Division $division, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $students = Student::query()->with('user:id,name')->where('division_id', $division->id)
            ->whereIn('status', [StudentStatus::Active, StudentStatus::Detained])->orderBy('enrollment_no')->get();
        $rows = $this->counts(fn (QueryBuilder $q) => $q->where('s.division_id', $division->id)->whereIn('r.student_id', $students->pluck('id')), $from, $to)
            ->groupBy('student_id');
        $subjects = Subject::query()->where('semester_id', $division->semester_id)->where('course_id', $division->course_id)->orderBy('code')->get(['id', 'code', 'name']);

        $list = [];

        foreach ($students as $student) {
            $cells = [];
            $total = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0];

            foreach ($rows->get($student->id, new Collection) as $row) {
                $cells[(int) $row->subject_id] = $this->calculator->summarize($this->toCounts($row))['percent'];

                foreach ($total as $key => $value) {
                    $total[$key] = $value + (int) $row->{$key};
                }
            }

            $overall = $this->calculator->summarize($total)['percent'];
            $list[] = ['student' => $student, 'cells' => $cells, 'overall' => $overall, 'band' => $this->band($overall)];
        }

        return ['subjects' => $subjects, 'students' => $list];
    }

    /**
     * Active students whose subject-wise % is in the shortage or warning band.
     *
     * @param  list<int>|null  $departmentIds  null = all departments
     * @return Collection<int, array{student_id: int, subject_id: int, held: int, attended: int, percent: float, band: 'shortage'|'warning'}>
     */
    public function shortages(?array $departmentIds = null, ?int $divisionId = null, ?CarbonInterface $from = null, ?CarbonInterface $to = null, bool $includeWarnings = true): Collection
    {
        return $this->counts(function (QueryBuilder $q) use ($departmentIds, $divisionId): void {
            $q->join('students as st', 'st.id', '=', 'r.student_id')
                ->where('st.status', StudentStatus::Active->value)->whereNull('st.deleted_at')
                ->whereColumn('st.division_id', 's.division_id');

            if ($divisionId !== null) {
                $q->where('s.division_id', $divisionId);
            }

            if ($departmentIds !== null) {
                $q->join('courses as c', 'c.id', '=', 'st.course_id')->whereIn('c.department_id', $departmentIds);
            }
        }, $from, $to)
            ->map(function (object $row): array {
                $summary = $this->calculator->summarize($this->toCounts($row));

                return ['student_id' => (int) $row->student_id, 'subject_id' => (int) $row->subject_id, 'held' => $summary['held'], 'attended' => $summary['attended'],
                    'percent' => (float) $summary['percent'], 'band' => $this->band($summary['percent'])];
            })
            ->filter(fn (array $r): bool => $r['band'] === 'shortage' || ($includeWarnings && $r['band'] === 'warning'))
            ->sortBy('percent')->values();
    }

    /**
     * Faculty marking compliance: timetabled lectures between $from and $to (no
     * Sundays or holidays, not after today) against lectures with submitted attendance.
     *
     * @param  list<int>|null  $departmentIds
     * @return list<array{faculty: Faculty, scheduled: int, submitted: int, percent: float|null}>
     */
    public function compliance(CarbonInterface $from, CarbonInterface $to, ?array $departmentIds = null): array
    {
        $to = $to->copy()->min(today());
        $holidays = Holiday::query()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->pluck('date')->map(fn ($d): string => $d->toDateString())->all();
        $entries = TimetableEntry::query()->with('faculty.user:id,name')
            ->when($departmentIds !== null, fn ($q) => $q->whereHas('faculty', fn ($f) => $f->whereIn('department_id', $departmentIds)))
            ->overlapping($from, $to)->get();

        $scheduled = [];
        $dates = $from->lte($to) ? CarbonPeriod::create($from, $to) : [];

        foreach ($dates as $date) {
            if ($date->isSunday() || in_array($date->toDateString(), $holidays, true)) {
                continue;
            }

            foreach ($entries as $entry) {
                if ($entry->isFor($date)) {
                    $scheduled[$entry->faculty_id] = ($scheduled[$entry->faculty_id] ?? 0) + 1;
                }
            }
        }

        $submitted = AttendanceSession::query()->whereNotNull('submitted_at')->where('is_extra', false)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('marked_by, count(*) as total')->groupBy('marked_by')->pluck('total', 'marked_by');

        return $entries->pluck('faculty')->unique('id')->sortBy(fn (Faculty $f): string => $f->user->name)->values()
            ->map(fn (Faculty $f): array => [
                'faculty' => $f,
                'scheduled' => $scheduled[$f->id] ?? 0,
                'submitted' => (int) ($submitted[$f->id] ?? 0),
                'percent' => $this->calculator->percent($scheduled[$f->id] ?? 0, (int) ($submitted[$f->id] ?? 0)),
            ])->all();
    }

    public function band(?float $percent): string
    {
        return AttendanceCalculator::band($percent, (float) setting('attendance.min_percent', 75), (float) setting('attendance.warn_buffer', 5));
    }

    /**
     * Status counts per (student, subject) from submitted records.
     *
     * @param  callable(QueryBuilder): mixed  $scope
     * @return Collection<int, object{student_id: int, subject_id: int, present: int, absent: int, late: int, leave: int}>
     */
    private function counts(callable $scope, ?CarbonInterface $from, ?CarbonInterface $to): Collection
    {
        $query = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
            ->join('subject_allocations as a', 'a.id', '=', 's.subject_allocation_id')
            ->whereNotNull('s.submitted_at') // a roll still being taken (QR) does not count yet
            ->when($from !== null, fn ($q) => $q->where('s.date', '>=', $from?->toDateString()))
            ->when($to !== null, fn ($q) => $q->where('s.date', '<=', $to?->toDateString()))
            ->groupBy('r.student_id', 'a.subject_id')
            ->selectRaw("r.student_id, a.subject_id,
                SUM(r.status = 'present') as present, SUM(r.status = 'absent') as absent,
                SUM(r.status = 'late') as late, SUM(r.status = 'leave') as `leave`");
        $scope($query);

        /** @var Collection<int, object{student_id: int, subject_id: int, present: int, absent: int, late: int, leave: int}> */
        return $query->get();
    }

    /**
     * Subject-wise attendance summary across submitted sessions (Phase 6D §6.1).
     *
     * @param  list<int>|null  $departmentIds
     * @return list<array{allocation_id: int, subject_id: int, subject_code: string, subject_name: string, division_id: int, division_label: string, faculty_name: string, sessions_held: int, total_marks: int, attended: int, percent: ?float}>
     */
    public function subjectWise(
        int $yearId,
        ?array $departmentIds = null,
        ?int $facultyId = null,
        ?int $divisionId = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
    ): array {
        if ($departmentIds === []) {
            return [];
        }

        $calc = AttendanceCalculator::fromSettings();

        $rows = DB::table('attendance_sessions as s')
            ->join('subject_allocations as a', 'a.id', '=', 's.subject_allocation_id')
            ->join('subjects as sub', 'sub.id', '=', 'a.subject_id')
            ->join('divisions as d', 'd.id', '=', 'a.division_id')
            ->join('courses as c', 'c.id', '=', 'd.course_id')
            ->join('semesters as sem', 'sem.id', '=', 'd.semester_id')
            ->join('faculties as f', 'f.id', '=', 'a.faculty_id')
            ->join('users as u', 'u.id', '=', 'f.user_id')
            ->leftJoin('attendance_records as r', 'r.session_id', '=', 's.id')
            ->where('a.academic_year_id', $yearId)
            ->whereNotNull('s.submitted_at')
            ->when($departmentIds !== null, fn (QueryBuilder $q) => $q->whereIn('c.department_id', $departmentIds))
            ->when($facultyId !== null, fn (QueryBuilder $q) => $q->where('a.faculty_id', $facultyId))
            ->when($divisionId !== null, fn (QueryBuilder $q) => $q->where('a.division_id', $divisionId))
            ->when($from !== null, fn (QueryBuilder $q) => $q->where('s.date', '>=', $from->toDateString()))
            ->when($to !== null, fn (QueryBuilder $q) => $q->where('s.date', '<=', $to->toDateString()))
            ->groupBy('a.id', 'sub.id', 'sub.code', 'sub.name', 'd.id', 'c.code', 'sem.number', 'd.name', 'u.name')
            ->orderBy('c.code')
            ->orderBy('sem.number')
            ->orderBy('d.name')
            ->orderBy('sub.code')
            ->selectRaw("a.id as allocation_id, sub.id as subject_id, sub.code as subject_code, sub.name as subject_name,
                d.id as division_id, c.code as course_code, sem.number as semester_number, d.name as division_name,
                u.name as faculty_name, COUNT(DISTINCT s.id) as sessions_held,
                SUM(CASE WHEN r.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN r.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN r.status = 'leave' THEN 1 ELSE 0 END) as leave_count")
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $summary = $calc->summarize([
                'present' => (int) $row->present,
                'absent' => (int) $row->absent,
                'late' => (int) $row->late,
                'leave' => (int) $row->leave_count,
            ]);

            $out[] = [
                'allocation_id' => (int) $row->allocation_id,
                'subject_id' => (int) $row->subject_id,
                'subject_code' => (string) $row->subject_code,
                'subject_name' => (string) $row->subject_name,
                'division_id' => (int) $row->division_id,
                'division_label' => $row->course_code.' Sem '.$row->semester_number.' · '.$row->division_name,
                'faculty_name' => (string) $row->faculty_name,
                'sessions_held' => (int) $row->sessions_held,
                'total_marks' => $summary['held'],
                'attended' => $summary['attended'],
                'percent' => $summary['percent'],
            ];
        }

        return $out;
    }

    /**
     * Month-wise attendance trend across submitted sessions (Phase 6D §6.1).
     *
     * @param  list<int>|null  $departmentIds
     * @return list<array{month_key: string, month_label: string, sessions_held: int, total_marks: int, attended: int, percent: ?float}>
     */
    public function monthWise(
        int $yearId,
        ?array $departmentIds = null,
        ?int $facultyId = null,
        ?int $divisionId = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
    ): array {
        if ($departmentIds === []) {
            return [];
        }

        $calc = AttendanceCalculator::fromSettings();

        $rows = DB::table('attendance_sessions as s')
            ->join('subject_allocations as a', 'a.id', '=', 's.subject_allocation_id')
            ->join('divisions as d', 'd.id', '=', 'a.division_id')
            ->join('courses as c', 'c.id', '=', 'd.course_id')
            ->leftJoin('attendance_records as r', 'r.session_id', '=', 's.id')
            ->where('a.academic_year_id', $yearId)
            ->whereNotNull('s.submitted_at')
            ->when($departmentIds !== null, fn (QueryBuilder $q) => $q->whereIn('c.department_id', $departmentIds))
            ->when($facultyId !== null, fn (QueryBuilder $q) => $q->where('a.faculty_id', $facultyId))
            ->when($divisionId !== null, fn (QueryBuilder $q) => $q->where('a.division_id', $divisionId))
            ->when($from !== null, fn (QueryBuilder $q) => $q->where('s.date', '>=', $from->toDateString()))
            ->when($to !== null, fn (QueryBuilder $q) => $q->where('s.date', '<=', $to->toDateString()))
            ->groupByRaw('YEAR(s.date), MONTH(s.date)')
            ->orderByRaw('YEAR(s.date) ASC, MONTH(s.date) ASC')
            ->selectRaw("YEAR(s.date) as yr, MONTH(s.date) as mo, COUNT(DISTINCT s.id) as sessions_held,
                SUM(CASE WHEN r.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN r.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN r.status = 'leave' THEN 1 ELSE 0 END) as leave_count")
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $summary = $calc->summarize([
                'present' => (int) $row->present,
                'absent' => (int) $row->absent,
                'late' => (int) $row->late,
                'leave' => (int) $row->leave_count,
            ]);

            $monthDate = Carbon::create((int) $row->yr, (int) $row->mo, 1);

            $out[] = [
                'month_key' => sprintf('%04d-%02d', (int) $row->yr, (int) $row->mo),
                'month_label' => $monthDate->format('M Y'),
                'sessions_held' => (int) $row->sessions_held,
                'total_marks' => $summary['held'],
                'attended' => $summary['attended'],
                'percent' => $summary['percent'],
            ];
        }

        return $out;
    }

    /**
     * Overall attendance percentage per student across all submitted sessions (one query for Risk & Dashboards).
     *
     * @param  list<int>  $studentIds
     * @return array<int, float|null> student_id => percent (null when no session recorded)
     */
    public function overallPercentsForStudents(
        array $studentIds,
        ?int $academicYearId = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
    ): array {
        if ($studentIds === []) {
            return [];
        }

        $calc = AttendanceCalculator::fromSettings();

        $rows = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
            ->join('subject_allocations as a', 'a.id', '=', 's.subject_allocation_id')
            ->whereIn('r.student_id', $studentIds)
            ->whereNotNull('s.submitted_at')
            ->when($academicYearId !== null, fn (QueryBuilder $q) => $q->where('a.academic_year_id', $academicYearId))
            ->when($from !== null, fn (QueryBuilder $q) => $q->where('s.date', '>=', $from->toDateString()))
            ->when($to !== null, fn (QueryBuilder $q) => $q->where('s.date', '<=', $to->toDateString()))
            ->groupBy('r.student_id')
            ->selectRaw("r.student_id,
                SUM(CASE WHEN r.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN r.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN r.status = 'leave' THEN 1 ELSE 0 END) as leave_count")
            ->get();

        $percents = [];

        foreach ($rows as $row) {
            $summary = $calc->summarize([
                'present' => (int) $row->present,
                'absent' => (int) $row->absent,
                'late' => (int) $row->late,
                'leave' => (int) $row->leave_count,
            ]);
            $percents[(int) $row->student_id] = $summary['percent'];
        }

        return $percents;
    }

    /**
     * @return array{present: int, absent: int, late: int, leave: int}
     */
    private function toCounts(object $row): array
    {
        return ['present' => (int) $row->present, 'absent' => (int) $row->absent, 'late' => (int) $row->late, 'leave' => (int) $row->leave];
    }
}
