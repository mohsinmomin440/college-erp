<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\ResultSubject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResultSubject */
final class ResultSubjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->whenLoaded('subject', fn (): array => [
                'id' => $this->subject->id,
                'code' => $this->subject->code,
                'name' => $this->subject->name,
            ]),
            'internal' => $this->internal,
            'external' => $this->external,
            'total' => $this->total,
            'max_total' => $this->max_total,
            'grade' => $this->grade,
            'grade_point' => $this->grade_point,
            'credits' => $this->credits,
            'credits_earned' => $this->credits_earned,
            'is_pass' => $this->is_pass,
            'is_absent' => $this->is_absent,
            'attempt_no' => $this->attempt_no,
        ];
    }
}
