<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Livewire\Academic\Forms\BatchForm;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Division;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Practical sub-groups of divisions.
 *
 * @extends MasterDataTable<Batch>
 */
final class BatchIndex extends MasterDataTable
{
    public BatchForm $form;

    public function mount(): void
    {
        parent::mount();

        if (! isset($this->filters['academic_year_id']) && ($year = $this->contextYearId()) !== null) {
            $this->filters['academic_year_id'] = (string) $year;
        }
    }

    public function updatedFiltersAcademicYearId(): void
    {
        unset($this->filters['division_id']);
    }

    public function create(): void
    {
        parent::create();
        $this->form->division_id = (string) ($this->filters['division_id'] ?? '');
    }

    protected function modelClass(): string
    {
        return Batch::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Batch::query()
            ->with(['division.course:id,code', 'division.semester:id,number', 'division.academicYear:id,name'])
            ->withCount('allocations')
            ->orderBy('division_id');
    }

    protected function columns(): array
    {
        return [
            Column::make('division', 'Division')->format(fn (Model $b): string => $b instanceof Batch ? $b->division->label() : ''),
            Column::make('name', 'Batch')->sortable()->searchable(),
            Column::make('division.academicYear.name', 'Year'),
            Column::make('allocations_count', 'Allocations')->alignRight(),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('academic_year_id', 'Year', AcademicYear::options())
                ->using(fn (Builder $q, string $v) => $q->whereHas('division', fn (Builder $d) => $d->where('academic_year_id', (int) $v))),
            Filter::make('division_id', 'Division', Division::options($this->selectedYear())),
        ];
    }

    protected function formData(): array
    {
        if ($this->editingId === null) {
            return ['divisions' => Division::options($this->selectedYear(), activeOnly: true)];
        }

        // Editing: offer the divisions of the batch's own year, whatever the filter shows.
        $year = Division::query()->whereKey((int) $this->form->division_id)->value('academic_year_id');

        return ['divisions' => Division::options($year === null ? null : (int) $year)];
    }

    private function selectedYear(): ?int
    {
        $year = $this->filters['academic_year_id'] ?? '';

        return $year === '' ? $this->contextYearId() : (int) $year;
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function noun(): string
    {
        return 'batch';
    }

    protected function description(): string
    {
        return 'Practical sub-groups of a division (shown for the selected year). Students join batches in Phase 2.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.batch';
    }

    protected function title(): string
    {
        return 'Batches';
    }
}
