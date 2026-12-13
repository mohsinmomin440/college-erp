<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AttendanceException;
use App\Models\AttendanceOverride;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Division;
use App\Models\Faculty;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Period;
use App\Models\Student;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Services\Dashboard\DashboardCache;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Attendance marking (Module 7): open a session (one per allocation +
 * division + batch + date + period), take the roll, submit (idempotent
 * upsert), lock after the edit window, override with a reason after that.
 */
final class AttendanceService
{
    private const DUPLICATE = 1062;

    /**
     * Today's (or $date's) lectures of a faculty member: their timetable slots
     * plus sessions they mark on that date (substitutions, extra lectures).
     * Nothing on holidays and Sundays.
     *
     * @return Collection<int, array{entry: TimetableEntry|null, session: AttendanceSession|null, period: Period, label: string}>
     */
    public function lecturesFor(Faculty $faculty, CarbonInterface $date, ?bool $blocked = null): Collection
    {
        $sessions = AttendanceSession::query()
            ->with(['allocation.subject:id,code,name', 'division.course:id,code', 'division.semester:id,number', 'batch:id,name', 'period'])
            ->where('date', $date->toDateString())
            ->where(fn ($q) => $q->where('marked_by', $faculty->id)->orWhereHas('allocation', fn ($a) => $a->where('faculty_id', $faculty->id)))
            ->get();

        $rows = new Collection;
        $isBlocked = $blocked ?? ($this->dayBlocker($date) !== null);

        if (! $isBlocked) {
            TimetableEntry::query()
                ->with(['allocation.subject:id,code,name', 'division.course:id,code', 'division.semester:id,number', 'batch:id,name', 'period', 'room:id,name'])
                ->where('faculty_id', $faculty->id)->on($date)->get()
                ->each(function (TimetableEntry $entry) use ($rows, $sessions): void {
                    $session = $sessions->first(fn (AttendanceSession $s): bool => $s->subject_allocation_id === $entry->subject_allocation_id && $s->period_id === $entry->period_id);
                    $rows->push(['entry' => $entry, 'session' => $session, 'period' => $entry->period, 'label' => $this->label($entry->allocation, $entry->division, $entry->batch?->name)]);
                });
        }

        foreach ($sessions as $session) {
            if (! $rows->contains(fn (array $r): bool => $r['session']?->id === $session->id)) {
                $rows->push(['entry' => null, 'session' => $session, 'period' => $session->period, 'label' => $this->label($session->allocation, $session->division, $session->batch?->name)]);
            }
        }

        return $rows->sortBy(fn (array $r): string => $r['period']->start_time)->values();
    }

    /**
     * Find or create the session. Two faculty opening it at once: the second gets
     * the existing one (unique index). Only the allocation's faculty may open a
     * regular lecture; substitutes get their session from SubstitutionService.
     *
     * @throws AttendanceException
     */
    public function open(SubjectAllocation $allocation, CarbonInterface $date, Period $period, Faculty $marker, ?TimetableEntry $entry = null, bool $isExtra = false): AttendanceSession
    {
        if (($blocker = $this->dayBlocker($date)) !== null) {
            throw new AttendanceException($blocker);
        }

        if ($period->is_break) {
            throw new AttendanceException('Attendance is not taken in a break.');
        }

        $existing = $this->find($allocation, $date, $period);

        if ($allocation->faculty_id !== $marker->id && $existing?->marked_by !== $marker->id) {
            throw new AttendanceException('Only the faculty allocated to this subject, or an assigned substitute, can take this attendance.');
        }

        if ($existing !== null) {
            return $existing;
        }

        if (! $isExtra && ($entry === null || ! $entry->isFor($date) || $entry->period_id !== $period->id || $entry->subject_allocation_id !== $allocation->id)) {
            throw new AttendanceException('This lecture is not in the timetable for that day and period. Mark it as an extra lecture instead.');
        }

        try {
            return DB::transaction(fn (): AttendanceSession => AttendanceSession::query()->create([
                'timetable_entry_id' => $isExtra ? null : $entry->id,
                'subject_allocation_id' => $allocation->id,
                'division_id' => $allocation->division_id,
                'batch_id' => $allocation->batch_id,
                'date' => $date->toDateString(),
                'period_id' => $period->id,
                'marked_by' => $marker->id,
                'status' => SessionStatus::Open,
                'is_extra' => $isExtra,
            ]));
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE && ($again = $this->find($allocation, $date, $period)) !== null) {
                return $again;
            }

            throw $e;
        }
    }

    /**
     * Students on the roll: once submitted, those with a record; before that, the
     * active/detained students of the division (and batch) today. A student who
     * moved division keeps the records of their old one.
     *
     * @return Collection<int, Student>
     */
    public function roster(AttendanceSession $session): Collection
    {
        if ($session->submitted_at !== null) {
            return Student::query()->with('user:id,name')
                ->whereIn('id', $session->records()->select('student_id'))
                ->orderBy('enrollment_no')->get();
        }

        return Student::query()->with('user:id,name')
            ->where('division_id', $session->division_id)
            ->whereIn('status', [StudentStatus::Active, StudentStatus::Detained])
            ->when($session->batch_id !== null, fn ($q) => $q->whereHas('batches', fn ($b) => $b->whereKey($session->batch_id)))
            ->orderBy('enrollment_no')->get();
    }

    /**
     * Starting status per student: the saved record; else Leave for an approved
     * leave on that date; else Absent once QR scans exist (only scanners are
     * present), otherwise Present.
     *
     * @param  Collection<int, Student>  $roster
     * @return array<int, string> student id => AttendanceStatus value
     */
    public function defaults(AttendanceSession $session, Collection $roster): array
    {
        $records = $session->records()->get(['student_id', 'status'])
            ->mapWithKeys(fn (AttendanceRecord $r): array => [$r->student_id => $r->status->value])->all();
        $onLeave = $this->studentsOnLeave($roster->pluck('id')->all(), $session->date);
        $fallback = $session->records()->where('via_qr', true)->exists() ? AttendanceStatus::Absent : AttendanceStatus::Present;

        return $roster->mapWithKeys(fn (Student $s): array => [
            $s->id => $records[$s->id] ?? (in_array($s->id, $onLeave, true) ? AttendanceStatus::Leave->value : $fallback->value),
        ])->all();
    }

    /**
     * Save the roll without marking the session as submitted (draft save for API).
     * If already submitted within the edit window, preserves submitted_at.
     *
     * @param  array<int|string, string>  $statuses  student id => AttendanceStatus value
     *
     * @throws AttendanceException
     */
    public function saveDraft(AttendanceSession $session, array $statuses, User $actor, ?string $topic = null): AttendanceSession
    {
        return $this->persistRoll($session, $statuses, $topic, markSubmitted: false);
    }

    /**
     * Save the roll. Re-submitting updates the same rows (never duplicates).
     *
     * @param  array<int|string, string>  $statuses  student id => AttendanceStatus value (missing students get their default)
     *
     * @throws AttendanceException
     */
    public function submit(AttendanceSession $session, array $statuses, User $actor, ?string $topic = null): AttendanceSession
    {
        return $this->persistRoll($session, $statuses, $topic, markSubmitted: true);
    }

    public function sessionState(?AttendanceSession $session): string
    {
        if ($session === null) {
            return 'not_started';
        }

        if (! $this->isEditable($session)) {
            return 'locked';
        }

        return $session->submitted_at !== null ? 'submitted' : 'draft';
    }

    /**
     * @param  array<int|string, string>  $statuses
     *
     * @throws AttendanceException
     */
    private function persistRoll(AttendanceSession $session, array $statuses, ?string $topic, bool $markSubmitted): AttendanceSession
    {
        return DB::transaction(function () use ($session, $statuses, $topic, $markSubmitted): AttendanceSession {
            /** @var AttendanceSession $session */
            $session = AttendanceSession::query()->whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->isEditable($session)) {
                throw new AttendanceException('This attendance is locked. Ask the HOD or Admin to change it (with a reason).');
            }

            $roster = $this->roster($session);
            $unknown = array_diff(array_map('intval', array_keys($statuses)), $roster->pluck('id')->all());

            if ($unknown !== []) {
                throw new AttendanceException('Some students are not on this class list.');
            }

            $final = array_replace($this->defaults($session, $roster), array_map('strval', $statuses));
            $now = now();
            $rows = [];

            foreach ($final as $studentId => $value) {
                $status = AttendanceStatus::tryFrom($value) ?? throw new AttendanceException('Unknown attendance status "'.$value.'".');
                $rows[] = ['session_id' => $session->id, 'student_id' => $studentId, 'status' => $status->value, 'created_at' => $now, 'updated_at' => $now];
            }

            if ($rows !== []) {
                AttendanceRecord::query()->upsert($rows, ['session_id', 'student_id'], ['status', 'updated_at']);
            }

            $updates = ['topic' => $topic ?? $session->topic];

            if ($markSubmitted) {
                $updates['submitted_at'] = $session->submitted_at ?? $now;
            }

            $session->forceFill($updates)->save();
            DashboardCache::invalidate('admin', 'hod');

            return $session;
        });
    }

    /**
     * Change one record of a locked session (HOD / Admin), with a mandatory reason
     * written to attendance_overrides.
     *
     * @throws AttendanceException
     */
    public function override(AttendanceRecord $record, AttendanceStatus $status, string $reason, ?User $actor): AttendanceRecord
    {
        if (trim($reason) === '') {
            throw new AttendanceException('Give a reason for changing locked attendance.');
        }

        return DB::transaction(function () use ($record, $status, $reason, $actor): AttendanceRecord {
            /** @var AttendanceRecord $record */
            $record = AttendanceRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($record->status === $status) {
                return $record;
            }

            AttendanceOverride::query()->create([
                'record_id' => $record->id,
                'old_status' => $record->status,
                'new_status' => $status,
                'reason' => mb_substr(trim($reason), 0, 500),
                'changed_by' => $actor?->id,
            ]);
            $record->forceFill(['status' => $status])->save();
            DashboardCache::invalidate('admin', 'hod');

            return $record;
        });
    }

    /** Open, and the edit window (attendance.edit_window_hours) has not passed. */
    public function isEditable(AttendanceSession $session): bool
    {
        return $session->status === SessionStatus::Open && ! $session->editWindowOver();
    }

    /** Lock every session whose edit window has passed (scheduled daily 01:00). Returns how many. */
    public function lockExpired(): int
    {
        $cutoff = now()->subHours((int) setting('attendance.edit_window_hours', 48));

        return AttendanceSession::query()
            ->where('status', SessionStatus::Open)->where('created_at', '<', $cutoff)
            ->update(['status' => SessionStatus::Locked->value, 'locked_at' => now(), 'updated_at' => now()]);
    }

    /** Why attendance cannot be taken on $date, or null. */
    public function dayBlocker(CarbonInterface $date): ?string
    {
        if ($date->copy()->startOfDay()->isAfter(Carbon::today())) {
            return __('Attendance cannot be marked for a future date.');
        }

        if ($date->isSunday() && ! (bool) setting('attendance.allow_sunday', false)) {
            return __('Attendance is not taken on Sundays.');
        }

        $holiday = Holiday::query()->where('date', $date->toDateString())->value('title');

        return $holiday === null ? null : __('It is a holiday (:title).', ['title' => $holiday]);
    }

    /**
     * Students with an approved leave covering $date.
     *
     * @param  list<int>  $studentIds
     * @return list<int>
     */
    public function studentsOnLeave(array $studentIds, CarbonInterface $date): array
    {
        if ($studentIds === []) {
            return [];
        }

        return LeaveRequest::query()->whereIn('student_id', $studentIds)->where('status', LeaveStatus::Approved)
            ->whereDate('from_date', '<=', $date)->whereDate('to_date', '>=', $date)
            ->pluck('student_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    private function find(SubjectAllocation $allocation, CarbonInterface $date, Period $period): ?AttendanceSession
    {
        return AttendanceSession::query()
            ->where('subject_allocation_id', $allocation->id)->where('division_id', $allocation->division_id)
            ->where('batch_key', $allocation->batch_id ?? 0)
            ->where('date', $date->toDateString())->where('period_id', $period->id)
            ->first();
    }

    private function label(SubjectAllocation $allocation, Division $division, ?string $batch): string
    {
        return $allocation->subject->code.' '.$allocation->subject->name.' · '.$division->label().($batch ? ' · '.$batch : '');
    }
}
