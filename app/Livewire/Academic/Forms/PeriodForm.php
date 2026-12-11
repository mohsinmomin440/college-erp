<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\Period;
use App\Rules\NoOverlappingRange;
use App\Services\Academic\MasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Period> */
final class PeriodForm extends MasterDataForm
{
    public string $name = '';

    public string $start_time = '';

    public string $end_time = '';

    public bool $is_break = false;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::unique('periods', 'name')->ignore($this->recordId())],
            'start_time' => ['required', 'date_format:H:i', new NoOverlappingRange(
                'periods', 'start_time', 'end_time', $this->end_time === '' ? null : $this->end_time.':00', $this->recordId(),
                touching: true, message: 'This time overlaps period :other.',
            )],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'is_break' => ['boolean'],
        ];
    }

    public function fillFrom(Model $record): void
    {
        $this->name = $record->name;
        $this->start_time = substr($record->start_time, 0, 5);
        $this->end_time = substr($record->end_time, 0, 5);
        $this->is_break = $record->is_break;
    }

    protected function handle(array $validated): Period
    {
        $record = $this->record ?? new Period;

        return app(MasterDataService::class)->save($record, $validated);
    }
}
