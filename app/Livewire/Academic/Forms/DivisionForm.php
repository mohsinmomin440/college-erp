<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\Division;
use App\Services\Academic\MasterDataService;
use App\Support\AcademicContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Division> */
final class DivisionForm extends MasterDataForm
{
    public string $academic_year_id = '';

    public string $course_id = '';

    public string $semester_id = '';

    public string $name = '';

    public string $capacity = '';

    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')],
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')],
            'semester_id' => ['required', 'integer', Rule::exists('semesters', 'id')->where('course_id', (int) $this->course_id)],
            'name' => ['required', 'string', 'max:20',
                Rule::unique('divisions', 'name')->where('semester_id', (int) $this->semester_id)->where('academic_year_id', (int) $this->academic_year_id)->ignore($this->recordId())],
            'capacity' => ['required', 'integer', 'between:1,500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'semester_id.exists' => 'Pick a semester of the selected course.',
            'name.unique' => 'This semester already has a division with that name in this year.',
        ];
    }

    public function defaults(): void
    {
        $this->academic_year_id = (string) (app(AcademicContext::class)->yearId() ?? '');
        $this->capacity = '60';
    }

    public function fillFrom(Model $record): void
    {
        $this->academic_year_id = (string) $record->academic_year_id;
        $this->course_id = (string) $record->course_id;
        $this->semester_id = (string) $record->semester_id;
        $this->name = $record->name;
        $this->capacity = (string) $record->capacity;
    }

    protected function handle(array $validated): Division
    {
        $record = $this->record ?? new Division;
        $validated['name'] = mb_strtoupper(trim((string) $validated['name']));

        return app(MasterDataService::class)->save($record, $validated);
    }
}
