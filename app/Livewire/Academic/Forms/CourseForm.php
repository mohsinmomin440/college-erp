<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\Course;
use App\Services\Academic\CourseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Course> */
final class CourseForm extends MasterDataForm
{
    public string $department_id = '';

    public string $name = '';

    public string $code = '';

    public string $duration_years = '';

    public string $total_semesters = '';

    public string $credits_required = '';

    public function rules(): array
    {
        $current = $this->record?->getAttribute('department_id');

        return [
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current ?? 0))],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:20', 'alpha_dash:ascii', Rule::unique('courses', 'code')->ignore($this->recordId())],
            'duration_years' => ['required', 'integer', 'between:1,6'],
            'total_semesters' => ['required', 'integer', 'between:1,12'],
            'credits_required' => ['nullable', 'integer', 'between:1,1000'],
        ];
    }

    public function fillFrom(Model $record): void
    {
        $this->department_id = (string) $record->department_id;
        $this->name = $record->name;
        $this->code = $record->code;
        $this->duration_years = (string) $record->duration_years;
        $this->total_semesters = (string) $record->total_semesters;
        $this->credits_required = (string) ($record->credits_required ?? '');
    }

    protected function handle(array $validated): Course
    {
        $validated['code'] = mb_strtoupper((string) $validated['code']);
        $validated['credits_required'] = self::nullable($validated['credits_required'] ?? '');
        $service = app(CourseService::class);

        $record = $this->record;

        return $record === null ? $service->create($validated) : $service->update($record, $validated);
    }
}
