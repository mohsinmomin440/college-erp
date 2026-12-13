<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\TimetableEntry;
use App\Support\ApiFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TimetableEntry */
final class TimetableEntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'day_of_week' => ApiFormat::enum($this->day_of_week),
            'period' => $this->whenLoaded('period', fn (): array => [
                'id' => $this->period->id,
                'name' => $this->period->name,
                'start_time' => substr($this->period->start_time, 0, 5),
                'end_time' => substr($this->period->end_time, 0, 5),
            ]),
            'subject' => $this->whenLoaded('allocation', fn (): ?array => $this->allocation->relationLoaded('subject') ? [
                'id' => $this->allocation->subject->id,
                'code' => $this->allocation->subject->code,
                'name' => $this->allocation->subject->name,
            ] : null),
            'faculty' => $this->whenLoaded('faculty', fn (): array => [
                'id' => $this->faculty->id,
                'name' => $this->faculty->relationLoaded('user') ? $this->faculty->user->name : null,
            ]),
            'room' => $this->whenLoaded('room', fn (): ?array => $this->room !== null ? [
                'id' => $this->room->id,
                'name' => $this->room->name,
            ] : null),
            'batch' => $this->whenLoaded('batch', fn (): ?array => $this->batch !== null ? [
                'id' => $this->batch->id,
                'name' => $this->batch->name,
            ] : null),
            'effective_from' => ApiFormat::date($this->effective_from),
            'effective_to' => ApiFormat::date($this->effective_to),
        ];
    }
}
