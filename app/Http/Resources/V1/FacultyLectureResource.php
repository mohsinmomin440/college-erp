<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\AttendanceSession;
use App\Models\Period;
use App\Models\TimetableEntry;
use App\Services\Attendance\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps one lecture item from AttendanceService::lecturesFor().
 *
 * @property array{entry: TimetableEntry|null, session: AttendanceSession|null, period: Period, label: string} $resource
 */
final class FacultyLectureResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $entry = $this->resource['entry'];
        $session = $this->resource['session'];
        $period = $this->resource['period'];
        $allocation = $entry !== null ? $entry->allocation : $session?->allocation;
        $division = $entry !== null ? $entry->division : $session?->division;
        $batch = $entry !== null ? $entry->batch : $session?->batch;
        $attendance = app(AttendanceService::class);

        return [
            'label' => $this->resource['label'],
            'subject_allocation_id' => $allocation?->id,
            'period_id' => $period->id,
            'timetable_entry_id' => $entry?->id,
            'is_extra' => $session !== null ? $session->is_extra : false,
            'is_substitution' => $session !== null && $allocation !== null && $session->marked_by !== $allocation->faculty_id,
            'session_id' => $session?->id,
            'state' => $attendance->sessionState($session),
            'subject' => $allocation !== null ? [
                'id' => $allocation->subject->id,
                'code' => $allocation->subject->code,
                'name' => $allocation->subject->name,
            ] : null,
            'division' => $division !== null ? [
                'id' => $division->id,
                'name' => $division->name,
                'label' => $division->label(),
            ] : null,
            'batch' => $batch !== null ? [
                'id' => $batch->id,
                'name' => $batch->name,
            ] : null,
            'period' => [
                'id' => $period->id,
                'name' => $period->name,
                'start_time' => substr($period->start_time, 0, 5),
                'end_time' => substr($period->end_time, 0, 5),
            ],
            'room' => $entry?->room !== null ? [
                'id' => $entry->room->id,
                'name' => $entry->room->name,
            ] : null,
        ];
    }
}
