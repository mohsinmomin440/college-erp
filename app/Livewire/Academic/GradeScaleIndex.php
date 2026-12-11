<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Livewire\Academic\Forms\GradeScaleForm;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Base\Table\Column;
use App\Models\GradeScale;
use App\Services\Academic\GradeScaleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends MasterDataTable<GradeScale>
 */
final class GradeScaleIndex extends MasterDataTable
{
    public GradeScaleForm $form;

    public function mount(): void
    {
        parent::mount();
        $this->sortDirection = $this->sortField === '' ? 'desc' : $this->sortDirection;
    }

    protected function modelClass(): string
    {
        return GradeScale::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return GradeScale::query();
    }

    protected function columns(): array
    {
        return [
            Column::make('grade', 'Grade')->sortable(),
            Column::make('min_percent', 'Percent')->sortable()->format(fn (Model $g): string => $g->getAttribute('min_percent').' – '.$g->getAttribute('max_percent')),
            Column::make('grade_point', 'Points')->sortable()->alignRight(),
            Column::make('is_pass', 'Result')->html()->format(fn (Model $g): string => view('partials.badge', [
                'color' => $g->getAttribute('is_pass') ? 'emerald' : 'rose',
                'text' => $g->getAttribute('is_pass') ? 'Pass' : 'Fail',
            ])->render()),
            $this->actionsColumn(),
        ];
    }

    protected function hasActiveFlag(): bool
    {
        return false;
    }

    protected function extraViewData(): array
    {
        return [...parent::extraViewData(), 'warnings' => app(GradeScaleService::class)->gaps()];
    }

    protected function defaultSort(): string
    {
        return 'min_percent';
    }

    protected function noun(): string
    {
        return 'grade band';
    }

    protected function description(): string
    {
        return 'Percentage → grade and grade point, used when results are computed. Bands may not overlap.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.grade-scale';
    }

    protected function title(): string
    {
        return 'Grade Scale';
    }
}
