<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Enums\HolidayType;
use App\Livewire\Academic\Forms\HolidayForm;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\Holiday;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends MasterDataTable<Holiday>
 */
final class HolidayIndex extends MasterDataTable
{
    public HolidayForm $form;

    public function mount(): void
    {
        parent::mount();

        if (! isset($this->filters['academic_year_id']) && ($year = $this->contextYearId()) !== null) {
            $this->filters['academic_year_id'] = (string) $year;
        }
    }

    protected function modelClass(): string
    {
        return Holiday::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Holiday::query()->with('academicYear:id,name');
    }

    protected function columns(): array
    {
        $format = (string) config('erp.formats.date');

        return [
            Column::make('date', 'Date')->sortable()->format(fn (Model $h): string => $h->getAttribute('date')->format($format).' ('.$h->getAttribute('date')->format('D').')'),
            Column::make('title', 'Title')->sortable()->searchable(),
            Column::make('type', 'Type')->html()->format(fn (Model $h): string => view('partials.badge', ['color' => $h->getAttribute('type')->color(), 'text' => $h->getAttribute('type')->label()])->render()),
            Column::make('academicYear.name', 'Year'),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('academic_year_id', 'Year', AcademicYear::options()),
            Filter::make('type', 'Type', HolidayType::options()),
        ];
    }

    protected function formData(): array
    {
        return ['years' => AcademicYear::options(activeOnly: $this->editingId === null), 'types' => HolidayType::options()];
    }

    protected function hasActiveFlag(): bool
    {
        return false;
    }

    protected function defaultSort(): string
    {
        return 'date';
    }

    protected function noun(): string
    {
        return 'holiday';
    }

    protected function description(): string
    {
        return 'No attendance is taken on holidays. Dates must fall inside their academic year.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.holiday';
    }

    protected function title(): string
    {
        return 'Holidays';
    }
}
