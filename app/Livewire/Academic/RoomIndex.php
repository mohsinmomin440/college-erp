<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Enums\RoomType;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Academic\Forms\RoomForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\Room;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends MasterDataTable<Room>
 */
final class RoomIndex extends MasterDataTable
{
    public RoomForm $form;

    protected function modelClass(): string
    {
        return Room::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Room::query();
    }

    protected function columns(): array
    {
        return [
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('type', 'Type')->html()->format(fn (Model $r): string => view('partials.badge', ['color' => $r->getAttribute('type')->color(), 'text' => $r->getAttribute('type')->label()])->render()),
            Column::make('capacity', 'Capacity')->sortable()->alignRight(),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        return [Filter::make('type', 'Type', RoomType::options())];
    }

    protected function formData(): array
    {
        return ['types' => RoomType::options()];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function noun(): string
    {
        return 'room';
    }

    protected function description(): string
    {
        return 'Classrooms, labs and halls used by the timetable and exams.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.room';
    }

    protected function title(): string
    {
        return 'Rooms';
    }
}
