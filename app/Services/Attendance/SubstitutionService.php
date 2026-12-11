<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\EmploymentStatus;
use App\Enums\SessionStatus;
use App\Exceptions\Domain\AttendanceException;
use App\Models\AttendanceSession;
use App\Models\Faculty;
use App\Models\TimetableEntry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Substitution (Module 6): the HOD gives one dated lecture to another faculty
 * member. That creates (or re-assigns) the attendance session with marked_by =
 * substitute; the allocation and the weekly timetable stay as they are.
 */
final class SubstitutionService
{
    /** @throws AttendanceException */
    public function assign(TimetableEntry $entry, CarbonInterface $date, Faculty $substitute, User $actor): AttendanceSession
    {
        $entry->loadMissing(['allocation', 'period']);

        if (! $entry->isFor($date)) {
            throw new AttendanceException('This lecture is not in the timetable on '.$date->format('d-m-Y').'.');
        }

        if ($date->copy()->startOfDay()->isBefore(today()->subDays(1))) {
            throw new AttendanceException('Substitutes can be assigned for today or later (yesterday at the latest).');
        }

        if ($substitute->id === $entry->faculty_id) {
            throw new AttendanceException('Pick a different faculty member as the substitute.');
        }

        if ($substitute->status !== EmploymentStatus::Active) {
            throw new AttendanceException('The substitute is not an active faculty member.');
        }

        if ($this->isBusy($substitute, $date, $entry->period_id)) {
            throw new AttendanceException('The substitute already has a lecture in that period.');
        }

        return DB::transaction(function () use ($entry, $date, $substitute, $actor): AttendanceSession {
            // A substitution is decided before the lecture: no future-date check here.
            $session = AttendanceSession::query()
                ->where('subject_allocation_id', $entry->subject_allocation_id)->where('batch_key', $entry->batch_id ?? 0)
                ->whereDate('date', $date)->where('period_id', $entry->period_id)
                ->lockForUpdate()->first();

            if ($session?->submitted_at !== null) {
                throw new AttendanceException('Attendance for this lecture is already submitted.');
            }

            $session ??= new AttendanceSession([
                'timetable_entry_id' => $entry->id,
                'subject_allocation_id' => $entry->subject_allocation_id,
                'division_id' => $entry->division_id,
                'batch_id' => $entry->batch_id,
                'date' => $date->toDateString(),
                'period_id' => $entry->period_id,
                'status' => SessionStatus::Open,
                'is_extra' => false,
            ]);
            $session->marked_by = $substitute->id;
            $session->save();

            activity('audit')->causedBy($actor)->performedOn($session)->event('substitution')
                ->withProperties(['original_faculty_id' => $entry->faculty_id, 'substitute_faculty_id' => $substitute->id])
                ->log('Substitute assigned');

            return $session;
        });
    }

    /** Has a lecture of their own, or another substitution, in that period on that date. */
    private function isBusy(Faculty $faculty, CarbonInterface $date, int $periodId): bool
    {
        return TimetableEntry::query()->where('faculty_id', $faculty->id)->where('period_id', $periodId)->on($date)->exists()
            || AttendanceSession::query()->where('marked_by', $faculty->id)->where('period_id', $periodId)->whereDate('date', $date)->exists();
    }
}
