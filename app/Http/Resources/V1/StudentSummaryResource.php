<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Student;
use App\Support\ApiFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Student */
final class StudentSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'enrollment_no' => $this->enrollment_no,
            'name' => $this->whenLoaded('user', fn (): string => $this->user->name),
            'status' => ApiFormat::enum($this->status),
            'course' => $this->whenLoaded('course', fn (): array => [
                'id' => $this->course->id,
                'code' => $this->course->code,
                'name' => $this->course->name,
            ]),
            'semester' => $this->whenLoaded('currentSemester', fn (): array => [
                'id' => $this->currentSemester->id,
                'number' => $this->currentSemester->number,
                'name' => $this->currentSemester->name,
            ]),
            'division' => $this->whenLoaded('division', fn (): ?array => $this->division !== null ? [
                'id' => $this->division->id,
                'name' => $this->division->name,
            ] : null),
        ];
    }
}
