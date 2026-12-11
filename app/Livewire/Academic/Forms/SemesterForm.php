<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\Course;
use App\Models\Semester;
use App\Services\Academic\MasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Semester> */
final class SemesterForm extends MasterDataForm
{
    public string $course_id = '';

    public string $number = '';

    public string $name = '';

    public function rules(): array
    {
        $max = (int) (Course::query()->whereKey((int) $this->course_id)->value('total_semesters') ?? 12);

        return [
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')],
            'number' => ['required', 'integer', 'between:1,'.$max,
                Rule::unique('semesters', 'number')->where('course_id', (int) $this->course_id)->ignore($this->recordId())],
            'name' => ['required', 'string', 'max:50'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'number.unique' => 'This course already has that semester.',
            'number.between' => 'The course has :max semesters; change the course to add more.',
        ];
    }

    public function fillFrom(Model $record): void
    {
        $this->course_id = (string) $record->course_id;
        $this->number = (string) $record->number;
        $this->name = $record->name;
    }

    protected function handle(array $validated): Semester
    {
        $record = $this->record ?? new Semester;

        return app(MasterDataService::class)->save($record, $validated);
    }
}
