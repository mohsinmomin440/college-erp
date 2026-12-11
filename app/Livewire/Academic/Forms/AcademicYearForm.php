<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\AcademicYear;
use App\Rules\NoOverlappingRange;
use App\Services\Academic\MasterDataService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<AcademicYear> */
final class AcademicYearForm extends MasterDataForm
{
    public string $name = '';

    public string $start_date = '';

    public string $end_date = '';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/', Rule::unique('academic_years', 'name')->ignore($this->recordId()), $this->consecutiveYears(...)],
            'start_date' => ['required', 'date', new NoOverlappingRange(
                'academic_years', 'start_date', 'end_date', $this->end_date, $this->recordId(),
                message: 'These dates overlap academic year :other.',
            )],
            'end_date' => ['required', 'date', 'after:start_date', 'before_or_equal:'.$this->maxEndDate()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.regex' => 'Use the format 2026-27.',
            'end_date.before_or_equal' => 'An academic year cannot be longer than about 18 months.',
        ];
    }

    public function fillFrom(Model $record): void
    {
        $this->name = $record->name;
        $this->start_date = $record->start_date->toDateString();
        $this->end_date = $record->end_date->toDateString();
    }

    protected function handle(array $validated): AcademicYear
    {
        $record = $this->record ?? new AcademicYear;

        return app(MasterDataService::class)->save($record, $validated);
    }

    /** "2026-27": the second part is the year after the first. */
    private function consecutiveYears(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/^(\d{4})-(\d{2})$/', $value, $m) === 1 && ((int) $m[1] + 1) % 100 !== (int) $m[2]) {
            $fail('The second year must follow the first, e.g. 2026-27.');
        }
    }

    private function maxEndDate(): string
    {
        $start = strtotime($this->start_date);

        return $start === false ? '9999-12-31' : date('Y-m-d', strtotime('+18 months', $start));
    }
}
