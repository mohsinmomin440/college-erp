<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Academic\Forms\PeriodForm;
use App\Livewire\Base\Table\Column;
use App\Models\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends MasterDataTable<Period>
 */
final class PeriodIndex extends MasterDataTable
{
    public PeriodForm $form;

    protected function modelClass(): string
    {
        return Period::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Period::query();
    }

    protected function columns(): array
    {
        return [
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('start_time', 'Time')->sortable()->format(fn (Model $p): string => $p instanceof Period ? $p->timeRange() : ''),
            Column::make('is_break', 'Kind')->html()->format(fn (Model $p): string => view('partials.badge', [
                'color' => $p->getAttribute('is_break') ? 'amber' : 'indigo',
                'text' => $p->getAttribute('is_break') ? 'Break' : 'Lecture',
            ])->render()),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function defaultSort(): string
    {
        return 'start_time';
    }

    protected function noun(): string
    {
        return 'period';
    }

    protected function description(): string
    {
        return 'The slots of the college day used by the timetable. Periods may touch but not overlap.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.period';
    }

    protected function title(): string
    {
        return 'Periods';
    }
}
