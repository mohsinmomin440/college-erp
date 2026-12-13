<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Result;
use App\Support\ApiFormat;
use App\Support\VerificationToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Result */
final class ResultResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $cgpa = $this->resource->getAttribute('api_cgpa');

        return [
            'id' => $this->id,
            'exam' => $this->whenLoaded('exam', fn (): array => [
                'id' => $this->exam->id,
                'name' => $this->exam->name,
                'type' => ApiFormat::enum($this->exam->type),
                'academic_year' => $this->exam->relationLoaded('academicYear') ? [
                    'id' => $this->exam->academicYear->id,
                    'name' => $this->exam->academicYear->name,
                ] : null,
            ]),
            'semester' => $this->whenLoaded('semester', fn (): array => [
                'id' => $this->semester->id,
                'number' => $this->semester->number,
                'name' => $this->semester->name,
            ]),
            'total_marks' => $this->total_marks,
            'max_marks' => $this->max_marks,
            'percentage' => $this->percentage,
            'sgpa' => $this->sgpa,
            'cgpa' => is_string($cgpa) ? $cgpa : null,
            'status' => ApiFormat::enum($this->result_status),
            'backlog_count' => $this->backlog_count,
            'published_at' => ApiFormat::dateTime($this->published_at),
            'revised_at' => ApiFormat::dateTime($this->revised_at),
            'verify_url' => VerificationToken::url(VerificationToken::PURPOSE_RESULT, $this->verification_id),
            'subjects' => $this->whenLoaded(
                'subjects',
                fn (): array => ResultSubjectResource::collection($this->subjects)->resolve($request),
            ),
        ];
    }
}
