<?php

declare(strict_types=1);

namespace App\Livewire\Attendance;

use App\Exceptions\Domain\DomainException;
use App\Models\AttendanceSession;
use App\Models\Faculty;
use App\Models\Period;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Faculty: the day's lectures → open / continue attendance; extra lectures (Module 7). */
final class TodayLectures extends Component
{
    #[Url]
    public string $date = '';

    public string $extra_allocation_id = '';

    public string $extra_period_id = '';

    public function mount(): void
    {
        abort_unless($this->faculty() !== null, 403);
        $this->date = $this->date !== '' ? $this->date : today()->toDateString();
    }

    public function open(int $entryId, AttendanceService $attendance): void
    {
        abort_unless($this->actor()->can('attendance.mark'), 403);
        $faculty = $this->facultyOrFail();
        $entry = TimetableEntry::query()->with(['allocation', 'period'])->where('faculty_id', $faculty->id)->findOrFail($entryId);

        $this->start(fn () => $attendance->open($entry->allocation, $this->day(), $entry->period, $faculty, $entry));
    }

    public function openExtra(AttendanceService $attendance): void
    {
        abort_unless($this->actor()->can('attendance.mark'), 403);
        $faculty = $this->facultyOrFail();
        $this->validate([
            'extra_allocation_id' => ['required', 'integer', Rule::exists('subject_allocations', 'id')->where('faculty_id', $faculty->id)],
            'extra_period_id' => ['required', 'integer', Rule::exists('periods', 'id')->where('is_break', false)],
        ], [], ['extra_allocation_id' => 'subject', 'extra_period_id' => 'period']);

        $allocation = SubjectAllocation::query()->findOrFail((int) $this->extra_allocation_id);
        $period = Period::query()->findOrFail((int) $this->extra_period_id);

        $this->start(fn () => $attendance->open($allocation, $this->day(), $period, $faculty, null, isExtra: true));
    }

    /** @param callable(): AttendanceSession $open */
    private function start(callable $open): void
    {
        try {
            $session = $open();
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->redirectRoute('attendance.session', ['session' => $session->id], navigate: true);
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

    private function faculty(): ?Faculty
    {
        return $this->actor()->faculty()->first();
    }

    private function facultyOrFail(): Faculty
    {
        return $this->faculty() ?? abort(403);
    }

    public function render(AttendanceService $attendance): View
    {
        $faculty = $this->facultyOrFail();
        $day = $this->day();

        return view('livewire.attendance.today', [
            'day' => $day,
            'blocker' => $attendance->dayBlocker($day),
            'lectures' => $attendance->lecturesFor($faculty, $day),
            'allocations' => SubjectAllocation::query()->with(['subject:id,code,name', 'division.course:id,code', 'division.semester:id,number', 'batch:id,name'])
                ->where('faculty_id', $faculty->id)->whereHas('division', fn ($q) => $q->where('is_active', true))->get()
                ->mapWithKeys(fn (SubjectAllocation $a): array => [$a->id => $a->subject->code.' · '.$a->division->label().($a->batch ? ' · '.$a->batch->name : '')])->all(),
            'periods' => Period::query()->where('is_active', true)->where('is_break', false)->orderBy('start_time')->get()
                ->mapWithKeys(fn (Period $p): array => [$p->id => $p->name.' ('.$p->timeRange().')'])->all(),
        ])->title('Mark attendance');
    }
}
