<?php

declare(strict_types=1);

namespace App\Livewire\Attendance;

use App\Enums\SessionStatus;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AttendanceSession;
use App\Models\Division;
use App\Models\User;
use App\Support\AcademicContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

/**
 * Attendance sessions for HOD / Admin (and faculty: their own), scoped by
 * AttendanceSession::visibleTo. Opens the roll for viewing or override.
 *
 * @extends BaseDataTable<AttendanceSession>
 */
final class SessionIndex extends BaseDataTable
{
    #[Url]
    public string $date = '';

    public string $sortDirection = 'desc';

    public function mount(): void
    {
        abort_unless(auth()->user()?->canAny(['attendance.override', 'attendance.mark']), 403);
        parent::mount();
    }

    public function updatedDate(): void
    {
        $this->resetPage();
    }

    protected function query(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return AttendanceSession::query()->visibleTo($user)
            ->with(['allocation.subject:id,code', 'division.course:id,code', 'division.semester:id,number', 'batch:id,name', 'period:id,name', 'marker.user:id,name'])
            ->withCount(['records as absent_count' => fn ($q) => $q->where('status', 'absent'), 'records'])
            ->when($this->date !== '', fn (Builder $q) => $q->whereDate('date', $this->date));
    }

    protected function columns(): array
    {
        $show = fn (Model $s): AttendanceSession => $s instanceof AttendanceSession ? $s : throw new \LogicException;

        return [
            Column::make('date', 'Date')->sortable()->format(fn (Model $s): string => $show($s)->date->format('d-m-Y')),
            Column::make('period', 'Period')->format(fn (Model $s): string => $show($s)->period->name),
            Column::make('subject', 'Subject')->format(fn (Model $s): string => $show($s)->allocation->subject->code),
            Column::make('division', 'Division')->format(fn (Model $s): string => $show($s)->division->label().($show($s)->batch_id !== null ? ' · '.$show($s)->batch->name : '')),
            Column::make('marker', 'Marked by')->format(fn (Model $s): string => $show($s)->marker->user->name),
            Column::make('records_count', 'Present / total')->alignRight()->format(fn (Model $s): string => ((int) $s->getAttribute('records_count') - (int) $s->getAttribute('absent_count')).' / '.$s->getAttribute('records_count')),
            Column::make('status', 'Status')->html()->format(fn (Model $s): string => view('partials.badge', [
                'color' => $show($s)->submitted_at === null ? 'amber' : $show($s)->status->color(),
                'text' => $show($s)->submitted_at === null ? 'Not submitted' : $show($s)->status->label(),
            ])->render()),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $s): string => '<a href="'.e(route('attendance.session', $s)).'" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">Open</a>'),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('division_id', 'Division', Division::options(app(AcademicContext::class)->yearId())),
            Filter::make('status', 'Status', [SessionStatus::Open->value => 'Open', SessionStatus::Locked->value => 'Locked', 'pending' => 'Not submitted'])
                ->using(fn (Builder $q, string $v) => $v === 'pending' ? $q->whereNull('submitted_at') : $q->where('status', $v)),
        ];
    }

    protected function defaultSort(): string
    {
        return 'date';
    }

    protected function emptyMessage(): string
    {
        return 'No attendance sessions found.';
    }

    protected function view(): string
    {
        return 'livewire.attendance.sessions';
    }

    protected function title(): string
    {
        return 'Attendance';
    }
}
