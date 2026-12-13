<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class OpenLectureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject_allocation_id' => ['required', 'integer', 'exists:subject_allocations,id'],
            'period_id' => ['required', 'integer', 'exists:periods,id'],
            'timetable_entry_id' => ['nullable', 'integer', 'exists:timetable_entries,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'is_extra' => ['nullable', 'boolean'],
        ];
    }
}
