<?php

declare(strict_types=1);

namespace App\Livewire\Attendance;

use App\Enums\EmploymentStatus;
use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Models\AttendanceSession;
use App\Models\Faculty;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Attendance\SubstitutionService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/** HOD / Admin: give a dated lecture to a substitute faculty member (Module 6). */
final class Substitutions extends Component
{
    #[Url]
    public string $date = '';

    /** @var array<int|string, string> timetable entry id => substitute faculty id */
    public array $substitute = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('attendance.override'), 403);
        $this->date = $this->date !== '' ? $this->date : today()->toDateString();
    }

    public function assign(int $entryId, SubstitutionService $substitutions): void
    {
        abort_unless($this->actor()->can('attendance.override'), 403);
        $entry = $this->entries()->firstWhere('id', $entryId) ?? abort(404);
        $this->validate(["substitute.$entryId" => ['required', 'integer', Rule::exists('faculties', 'id')]], [], ["substitute.$entryId" => 'substitute']);

        try {
            $substitutions->assign($entry, $this->day(), Faculty::query()->findOrFail((int) $this->substitute[$entryId]), $this->actor());
            Toast::success('Substitute assigned. The lecture now appears in their list for that day.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    private function day(): Carbon
    {
        try {
            return Carbon::parse($this->date)->startOfDay();
        } catch (\Throwable) {
            return today();
        }
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /** @return list<int>|null null = every department */
    private function departmentIds(): ?array
    {
        return $this->actor()->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]) ? null : TimetablePolicy::hodDepartmentIds($this->actor());
    }

    /** @return Collection<int, TimetableEntry> */
    private function entries(): Collection
    {
        $departments = $this->departmentIds();

        return TimetableEntry::query()
            ->with(['allocation.subject:id,code,name', 'division.course:id,code,department_id', 'division.semester:id,number', 'batch:id,name', 'period', 'faculty.user:id,name'])
            ->on($this->day())
            ->when($departments !== null, fn ($q) => $q->whereHas('division.course', fn ($c) => $c->whereIn('department_id', $departments)))
            ->get()->sortBy(fn (TimetableEntry $e): string => $e->period->start_time.$e->division_id)->values();
    }

    public function render(): View
    {
        $entries = $this->entries();
        $departments = $this->departmentIds();

        return view('livewire.attendance.substitutions', [
            'entries' => $entries,
            'sessions' => AttendanceSession::query()->with('marker.user:id,name')->whereIn('timetable_entry_id', $entries->pluck('id'))
                ->whereDate('date', $this->day())->get()->keyBy('timetable_entry_id'),
            'faculty' => Faculty::query()->with('user:id,name')->where('status', EmploymentStatus::Active)
                ->when($departments !== null, fn ($q) => $q->whereIn('department_id', $departments))
                ->get()->sortBy(fn (Faculty $f): string => $f->user->name)
                ->mapWithKeys(fn (Faculty $f): array => [$f->id => $f->user->name])->all(),
        ])->title('Substitutions');
    }
}
