<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Enums\SubjectType;
use App\Models\Subject;
use App\Services\Academic\MasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Subject> */
final class SubjectForm extends MasterDataForm
{
    public string $course_id = '';

    public string $semester_id = '';

    public string $code = '';

    public string $name = '';

    public string $type = '';

    public string $credits = '';

    public string $internal_max = '';

    public string $external_max = '';

    public string $internal_pass = '';

    public string $external_pass = '';

    public string $total_pass = '';

    public function rules(): array
    {
        $total = (int) $this->internal_max + (int) $this->external_max;

        return [
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')],
            'semester_id' => ['required', 'integer', Rule::exists('semesters', 'id')->where('course_id', (int) $this->course_id)],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/]+$/', Rule::unique('subjects', 'code')->ignore($this->recordId())],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(SubjectType::class)],
            'credits' => ['required', 'integer', 'between:0,20'],
            'internal_max' => ['required', 'integer', 'between:0,1000'],
            'external_max' => ['required', 'integer', 'between:0,1000'],
            'internal_pass' => ['required', 'integer', 'min:0', 'lte:internal_max'],
            'external_pass' => ['required', 'integer', 'min:0', 'lte:external_max'],
            'total_pass' => ['required', 'integer', 'min:0', 'max:'.$total],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'semester_id.exists' => 'Pick a semester of the selected course.',
            'code.regex' => 'Use letters, digits, "-" or "/" only.',
            'internal_pass.lte' => 'Cannot exceed the internal maximum.',
            'external_pass.lte' => 'Cannot exceed the external maximum.',
            'total_pass.max' => 'Cannot exceed the total maximum (:max).',
        ];
    }

    /** @return array<string, string> */
    public function validationAttributes(): array
    {
        return ['internal_max' => 'internal maximum', 'external_max' => 'external maximum'];
    }

    public function fillFrom(Model $record): void
    {
        foreach (['course_id', 'semester_id', 'code', 'name', 'credits', 'internal_max', 'external_max', 'internal_pass', 'external_pass', 'total_pass'] as $field) {
            $this->{$field} = (string) $record->getAttribute($field);
        }

        $this->type = $record->type->value;
    }

    protected function handle(array $validated): Subject
    {
        $record = $this->record ?? new Subject;
        $validated['code'] = mb_strtoupper((string) $validated['code']);

        return app(MasterDataService::class)->save($record, $validated);
    }
}
