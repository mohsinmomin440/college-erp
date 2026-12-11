<?php

declare(strict_types=1);

namespace App\Livewire\Timetable;

use App\Enums\RoleName;
use App\Enums\Weekday;
use App\Exceptions\Domain\DomainException;
use App\Models\Division;
use App\Models\Period;
use App\Models\Room;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Timetable\TimetableService;
use App\Support\AcademicContext;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Weekly timetable builder (Module 6): pick a division → grid of days ×
 * periods → click a cell to add a lecture (allocation + room) or edit one.
 */
final class TimetableBuilder extends Component
{
    public const MODAL = 'timetable-entry';

    #[Url(as: 'division')]
    public string $division_id = '';

    #[Locked]
    public ?int $editingId = null;

    public string $day_of_week = '';

    public string $period_id = '';

    public string $subject_allocation_id = '';

    public string $room_id = '';

    public string $effective_from = '';

    public string $effective_to = '';

    public function mount(): void
    {
        $this->authorize('build', TimetableEntry::class);
    }

    public function openCell(int $day, int $periodId): void
    {
        $division = $this->division();
        $this->authorize('manageDivision', [TimetableEntry::class, $division]);

        $this->resetForm();
        $this->day_of_week = (string) $day;
        $this->period_id = (string) $periodId;
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function edit(int $entryId): void
    {
        $entry = $this->entry($entryId);
        $this->resetForm();
        $this->editingId = $entry->id;
        $this->day_of_week = (string) $entry->day_of_week->value;
        $this->period_id = (string) $entry->period_id;
        $this->subject_allocation_id = (string) $entry->subject_allocation_id;
        $this->room_id = (string) $entry->room_id;
        $this->effective_from = $entry->effective_from->toDateString();
        $this->effective_to = (string) $entry->effective_to?->toDateString();
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function save(TimetableService $timetable): void
    {
        $division = $this->division();
        $this->authorize('manageDivision', [TimetableEntry::class, $division]);
        $entry = $this->editingId === null ? null : $this->entry($this->editingId);

        $validated = $this->validate([
            'day_of_week' => ['required', Rule::enum(Weekday::class)],
            'period_id' => ['required', 'integer', Rule::exists('periods', 'id')],
            'subject_allocation_id' => ['required', 'integer', Rule::exists('subject_allocations', 'id')->where('division_id', $division->id)],
            'room_id' => ['nullable', 'integer', Rule::exists('rooms', 'id')],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ], [], ['subject_allocation_id' => 'subject', 'room_id' => 'room']);

        try {
            $timetable->save($entry, ['division_id' => $division->id, ...$validated]);
        } catch (DomainException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        $this->dispatch('close-modal', name: self::MODAL);
        Toast::success($entry === null ? 'Lecture added.' : 'Lecture updated.', $this);
        $this->resetForm();
    }

    public function delete(int $entryId, TimetableService $timetable): void
    {
        $timetable->delete($this->entry($entryId));
        $this->dispatch('close-modal', name: self::MODAL);
        Toast::success('Lecture removed.', $this);
        $this->resetForm();
    }

    private function entry(int $id): TimetableEntry
    {
        $entry = TimetableEntry::query()->with('division')->where('division_id', (int) $this->division_id)->findOrFail($id);
        $this->authorize('update', $entry);

        return $entry;
    }

    private function division(): Division
    {
        return Division::query()->with(['course', 'academicYear'])->findOrFail((int) $this->division_id);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'day_of_week', 'period_id', 'subject_allocation_id', 'room_id', 'effective_from', 'effective_to');
        $this->resetErrorBag();
    }

    /** @return array<int, string> divisions the user may build, of the year in view */
    private function divisionOptions(User $user, ?int $yearId): array
    {
        $options = Division::options($yearId, activeOnly: true);

        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $options;
        }

        $allowed = Division::query()->whereIn('id', array_keys($options))
            ->whereHas('course', fn ($q) => $q->whereIn('department_id', TimetablePolicy::hodDepartmentIds($user)))
            ->pluck('id')->all();

        return array_intersect_key($options, array_flip($allowed));
    }

    public function render(AcademicContext $context, TimetableService $timetable): View
    {
        /** @var User $user */
        $user = auth()->user();
        $divisions = $this->divisionOptions($user, $context->yearId());

        if ($this->division_id !== '' && ! isset($divisions[(int) $this->division_id])) {
            $this->division_id = ''; // not in this year, or not the HOD's department
        }

        $division = $this->division_id === '' ? null : $this->division();

        return view('livewire.timetable.builder', [
            'divisions' => $divisions,
            'division' => $division,
            'periods' => Period::query()->where('is_active', true)->orderBy('start_time')->get(),
            'days' => Weekday::cases(),
            'cells' => $division === null ? [] : $timetable->grid(['division_id' => $division->id], $division->academic_year_id)
                ->groupBy(fn (TimetableEntry $e): string => $e->day_of_week->value.'-'.$e->period_id)->all(),
            'allocations' => $division === null ? [] : SubjectAllocation::query()
                ->with(['subject:id,code,name', 'faculty.user:id,name', 'batch:id,name'])
                ->where('division_id', $division->id)->get()
                ->mapWithKeys(fn (SubjectAllocation $a): array => [$a->id => $a->subject->code.' '.$a->subject->name.($a->batch ? ' · '.$a->batch->name : '').' — '.$a->faculty->user->name])
                ->all(),
            'rooms' => Room::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'modal' => self::MODAL,
        ])->title('Timetable builder');
    }
}
