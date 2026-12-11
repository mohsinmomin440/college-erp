<?php

declare(strict_types=1);

namespace App\Services\Timetable;

use App\Enums\Weekday;
use App\Exceptions\Domain\SlotConflictException;
use App\Exceptions\Domain\TimetableException;
use App\Models\Division;
use App\Models\Period;
use App\Models\Room;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Weekly timetable (Module 6). Every write runs assertNoConflict() inside a
 * transaction that locks the slot's rows (year + day + period); the unique
 * indexes on faculty and room are the final safety net (1062 → SlotConflictException).
 */
final class TimetableService
{
    private const DUPLICATE = 1062;

    /**
     * @param  array<string, mixed>  $data  division_id, day_of_week, period_id, subject_allocation_id, room_id?, effective_from?, effective_to?
     *
     * @throws SlotConflictException
     * @throws TimetableException
     */
    public function save(?TimetableEntry $entry, array $data): TimetableEntry
    {
        $division = Division::query()->with('academicYear')->findOrFail((int) $data['division_id']);
        $allocation = SubjectAllocation::query()->findOrFail((int) $data['subject_allocation_id']);
        $period = Period::query()->findOrFail((int) $data['period_id']);
        $day = Weekday::tryFrom((int) $data['day_of_week']) ?? throw new TimetableException('Pick a day from Monday to Saturday.');
        $roomId = ($data['room_id'] ?? null) ? (int) $data['room_id'] : null;
        $year = $division->academicYear;

        if ($allocation->division_id !== $division->id) {
            throw new TimetableException('The subject allocation does not belong to this division.');
        }

        if ($period->is_break) {
            throw new TimetableException($period->name.' is a break; lectures cannot be scheduled in it.');
        }

        if ($entry?->period_id !== $period->id && ! $period->is_active) {
            throw new TimetableException($period->name.' is inactive.');
        }

        if ($roomId !== null && $entry?->room_id !== $roomId && ! Room::query()->whereKey($roomId)->where('is_active', true)->exists()) {
            throw new TimetableException('This room is inactive.');
        }

        $from = ($data['effective_from'] ?? null) ? Carbon::parse((string) $data['effective_from'])->startOfDay() : $year->start_date->copy();
        $to = ($data['effective_to'] ?? null) ? Carbon::parse((string) $data['effective_to'])->startOfDay() : null;

        if ($from->lt($year->start_date) || $from->gt($year->end_date) || ($to !== null && ($to->lt($from) || $to->gt($year->end_date)))) {
            throw new TimetableException(sprintf(
                'Effective dates must fall inside %s (%s to %s), and "to" may not be before "from".',
                $year->name, $year->start_date->format('d-m-Y'), $year->end_date->format('d-m-Y'),
            ));
        }

        $entry ??= new TimetableEntry;
        $entry->fill([
            'academic_year_id' => $year->id,
            'semester_id' => $division->semester_id,
            'division_id' => $division->id,
            'batch_id' => $allocation->batch_id,
            'day_of_week' => $day,
            'period_id' => $period->id,
            'subject_allocation_id' => $allocation->id,
            'faculty_id' => $allocation->faculty_id,
            'room_id' => $roomId,
            'effective_from' => $from,
            'effective_to' => $to,
        ]);

        return $this->persist($entry);
    }

    public function delete(TimetableEntry $entry): void
    {
        DB::transaction(fn () => $entry->delete()); // sessions keep their data (timetable_entry_id → null)
    }

    /**
     * The allocation's faculty changed: its timetable entries follow, if the new
     * faculty is free in every slot (called by SubjectAllocationService inside its transaction).
     *
     * @throws SlotConflictException
     */
    public function reassignFaculty(SubjectAllocation $allocation): void
    {
        TimetableEntry::query()->where('subject_allocation_id', $allocation->id)
            ->where('faculty_id', '!=', $allocation->faculty_id)
            ->get()
            ->each(function (TimetableEntry $entry) use ($allocation): void {
                $entry->faculty_id = $allocation->faculty_id;
                $this->persist($entry);
            });
    }

    /**
     * Module 6 conflict rules for an entry about to be saved: 1 faculty busy,
     * 2 room busy, 3 division/batch overlap (a whole-division entry clashes with
     * anything; batches clash with the whole division or the same batch). Only
     * entries whose effective dates overlap can clash (rule 5); breaks are refused in save() (rule 4).
     *
     * @throws SlotConflictException
     */
    public function assertNoConflict(TimetableEntry $entry): void
    {
        $clashes = TimetableEntry::query()
            ->with(['faculty.user:id,name', 'room:id,name', 'division.course:id,code', 'division.semester:id,number', 'allocation.subject:id,code', 'batch:id,name'])
            ->where('academic_year_id', $entry->academic_year_id)
            ->where('day_of_week', $entry->day_of_week)
            ->where('period_id', $entry->period_id)
            ->when($entry->exists, fn ($q) => $q->whereKeyNot($entry->getKey()))
            ->overlapping($entry->effective_from, $entry->effective_to)
            ->lockForUpdate()
            ->get();

        if (($busy = $clashes->firstWhere('faculty_id', $entry->faculty_id)) !== null) {
            throw new SlotConflictException('Faculty busy: '.$busy->faculty->user->name.' already teaches '.$this->describe($busy).' in this slot.');
        }

        if ($entry->room_id !== null && ($busy = $clashes->firstWhere('room_id', $entry->room_id)) !== null) {
            throw new SlotConflictException('Room busy: '.$busy->room?->name.' is used by '.$this->describe($busy).' in this slot.');
        }

        $sameDivision = $clashes->where('division_id', $entry->division_id)->first(
            fn (TimetableEntry $other): bool => $entry->batch_id === null || $other->batch_id === null || $other->batch_id === $entry->batch_id,
        );

        if ($sameDivision !== null) {
            throw new SlotConflictException(($entry->batch_id === null ? 'The division' : 'This batch').' already has '.$this->describe($sameDivision).' in this slot.');
        }
    }

    /**
     * Entries for a weekly grid: of a division, a faculty member or a room,
     * optionally only those in force on $on or later.
     *
     * @param  array{division_id?: int, faculty_id?: int, room_id?: int, batch_ids?: list<int>}  $filter
     * @return Collection<int, TimetableEntry>
     */
    public function grid(array $filter, ?int $yearId, ?Carbon $on = null): Collection
    {
        return TimetableEntry::query()
            ->with(['allocation.subject:id,code,name', 'faculty.user:id,name', 'room:id,name', 'batch:id,name', 'period', 'division.course:id,code', 'division.semester:id,number'])
            ->when($yearId !== null, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when(isset($filter['division_id']), fn ($q) => $q->where('division_id', $filter['division_id']))
            ->when(isset($filter['batch_ids']), fn ($q) => $q->where(fn ($w) => $w->whereNull('batch_id')->orWhereIn('batch_id', $filter['batch_ids'] ?? [])))
            ->when(isset($filter['faculty_id']), fn ($q) => $q->where('faculty_id', $filter['faculty_id']))
            ->when(isset($filter['room_id']), fn ($q) => $q->where('room_id', $filter['room_id']))
            ->when($on !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on)))
            ->orderBy('day_of_week')->orderBy('period_id')->orderBy('batch_id')
            ->get();
    }

    /** @throws SlotConflictException */
    private function persist(TimetableEntry $entry): TimetableEntry
    {
        try {
            DB::transaction(function () use ($entry): void {
                $this->assertNoConflict($entry);
                $entry->save();
            });
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE) {
                throw new SlotConflictException('This slot was just taken by another entry. Reload and try again.');
            }

            throw $e;
        }

        return $entry;
    }

    private function describe(TimetableEntry $entry): string
    {
        return $entry->allocation->subject->code.' ('.$entry->division->label().($entry->batch ? ' · '.$entry->batch->name : '').')';
    }
}
