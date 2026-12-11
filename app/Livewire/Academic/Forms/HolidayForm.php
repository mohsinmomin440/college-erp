<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Enums\HolidayType;
use App\Models\AcademicYear;
use App\Models\Holiday;
use App\Services\Academic\MasterDataService;
use App\Support\AcademicContext;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Holiday> */
final class HolidayForm extends MasterDataForm
{
    public string $academic_year_id = '';

    public string $date = '';

    public string $title = '';

    public string $type = '';

    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')],
            'date' => ['required', 'date', $this->withinYear(...),
                Rule::unique('holidays', 'date')->where('academic_year_id', (int) $this->academic_year_id)->ignore($this->recordId())],
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(HolidayType::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['date.unique' => 'There is already a holiday on this date.'];
    }

    public function defaults(): void
    {
        $this->academic_year_id = (string) (app(AcademicContext::class)->yearId() ?? '');
    }

    public function fillFrom(Model $record): void
    {
        $this->academic_year_id = (string) $record->academic_year_id;
        $this->date = $record->date->toDateString();
        $this->title = $record->title;
        $this->type = $record->type->value;
    }

    protected function handle(array $validated): Holiday
    {
        $record = $this->record ?? new Holiday;

        return app(MasterDataService::class)->save($record, $validated);
    }

    private function withinYear(string $attribute, mixed $value, Closure $fail): void
    {
        $year = AcademicYear::query()->find((int) $this->academic_year_id);

        if ($year !== null && is_string($value) && strtotime($value) !== false
            && ($value < $year->start_date->toDateString() || $value > $year->end_date->toDateString())) {
            $fail('The date must fall inside academic year '.$year->name.'.');
        }
    }
}
