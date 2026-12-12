<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\AttendanceSession;
use App\Services\Attendance\AttendanceService;
use App\Support\ApiFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AttendanceSession */
final class AttendanceSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $attendance = app(AttendanceService::class);

        return [
            'id' => $this->id,
            'date' => ApiFormat::date($this->date),
            'status' => ApiFormat::enum($this->status),
            'state' => $attendance->sessionState($this->resource),
            'editable' => $attendance->isEditable($this->resource),
            'is_extra' => $this->is_extra,
            'topic' => $this->topic,
            'submitted_at' => ApiFormat::dateTime($this->submitted_at),
            'locked_at' => ApiFormat::dateTime($this->locked_at),
            'subject_allocation_id' => $this->subject_allocation_id,
            'subject' => $this->whenLoaded('allocation', fn (): ?array => $this->allocation->relationLoaded('subject') ? [
                'id' => $this->allocation->subject->id,
                'code' => $this->allocation->subject->code,
                'name' => $this->allocation->subject->name,
            ] : null),
            'division' => $this->whenLoaded('division', fn (): array => [
                'id' => $this->division->id,
                'name' => $this->division->name,
                'label' => $this->division->relationLoaded('course') && $this->division->relationLoaded('semester')
                    ? $this->division->label()
                    : $this->division->name,
            ]),
            'batch' => $this->whenLoaded('batch', fn (): ?array => $this->batch !== null ? [
                'id' => $this->batch->id,
                'name' => $this->batch->name,
            ] : null),
            'period' => $this->whenLoaded('period', fn (): array => [
                'id' => $this->period->id,
                'name' => $this->period->name,
                'start_time' => substr($this->period->start_time, 0, 5),
                'end_time' => substr($this->period->end_time, 0, 5),
            ]),
            'marked_by' => $this->whenLoaded('marker', fn (): array => [
                'id' => $this->marker->id,
                'name' => $this->marker->relationLoaded('user') ? $this->marker->user->name : null,
            ]),
        ];
    }
}
