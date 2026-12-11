<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\GradeScale;
use App\Rules\NoOverlappingRange;
use App\Services\Academic\MasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<GradeScale> */
final class GradeScaleForm extends MasterDataForm
{
    public string $min_percent = '';

    public string $max_percent = '';

    public string $grade = '';

    public string $grade_point = '';

    public bool $is_pass = true;

    public function rules(): array
    {
        return [
            'min_percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100', new NoOverlappingRange(
                'grade_scales', 'min_percent', 'max_percent', $this->max_percent, $this->recordId(),
                message: 'This band overlaps grade :other.', labelColumn: 'grade',
            )],
            'max_percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100', 'gte:min_percent'],
            'grade' => ['required', 'string', 'max:5', Rule::unique('grade_scales', 'grade')->ignore($this->recordId())],
            'grade_point' => ['required', 'numeric', 'decimal:0,2', 'between:0,10'],
            'is_pass' => ['boolean'],
        ];
    }

    public function fillFrom(Model $record): void
    {
        $this->min_percent = $record->min_percent;
        $this->max_percent = $record->max_percent;
        $this->grade = $record->grade;
        $this->grade_point = $record->grade_point;
        $this->is_pass = $record->is_pass;
    }

    protected function handle(array $validated): GradeScale
    {
        $record = $this->record ?? new GradeScale;
        $validated['grade'] = mb_strtoupper(trim((string) $validated['grade']));

        return app(MasterDataService::class)->save($record, $validated);
    }
}
