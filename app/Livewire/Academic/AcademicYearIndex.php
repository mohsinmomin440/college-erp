<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Exceptions\Domain\DomainException;
use App\Livewire\Academic\Forms\AcademicYearForm;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Base\Table\Column;
use App\Models\AcademicYear;
use App\Services\Academic\AcademicYearService;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends MasterDataTable<AcademicYear>
 */
final class AcademicYearIndex extends MasterDataTable
{
    public AcademicYearForm $form;

    public function setCurrent(int $id): void
    {
        $year = $this->findRecord($id);
        $this->authorize('update', $year);

        try {
            app(AcademicYearService::class)->setCurrent($year, $this->actor());
            Toast::success($year->name.' is now the current academic year.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    protected function modelClass(): string
    {
        return AcademicYear::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return AcademicYear::query()->withCount(['divisions', 'holidays']);
    }

    protected function columns(): array
    {
        $date = (string) config('erp.formats.date');

        return [
            Column::make('name', 'Year')->sortable()->searchable()->html()->format(fn (Model $y): string => e($y->getAttribute('name'))
                .($y->getAttribute('is_current') ? ' '.view('partials.badge', ['color' => 'indigo', 'text' => 'Current'])->render() : '')),
            Column::make('start_date', 'Starts')->sortable()->format(fn (Model $y): string => $y->getAttribute('start_date')->format($date)),
            Column::make('end_date', 'Ends')->sortable()->format(fn (Model $y): string => $y->getAttribute('end_date')->format($date)),
            Column::make('divisions_count', 'Divisions')->alignRight(),
            Column::make('holidays_count', 'Holidays')->alignRight(),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function defaultSort(): string
    {
        return 'start_date';
    }

    public function mount(): void
    {
        parent::mount();
        $this->sortDirection = $this->sortField === '' ? 'desc' : $this->sortDirection;
    }

    protected function extraRowActionsView(): string
    {
        return 'livewire.academic._year-actions';
    }

    protected function noun(): string
    {
        return 'academic year';
    }

    protected function description(): string
    {
        return 'Only one year is current; it is the default everywhere. Deleting is allowed only while nothing uses the year.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.academic-year';
    }

    protected function title(): string
    {
        return 'Academic Years';
    }

    protected function emptyMessage(): string
    {
        return 'No academic years yet. Add the first one, then make it current.';
    }
}
