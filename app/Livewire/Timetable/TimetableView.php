<?php

declare(strict_types=1);

namespace App\Livewire\Timetable;

use App\Enums\Weekday;
use App\Models\Division;
use App\Models\Faculty;
use App\Models\Period;
use App\Models\Room;
use App\Models\Student;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Services\Timetable\TimetableService;
use App\Support\AcademicContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Read-only weekly timetable of a faculty member (with weekly workload), a
 * room, a division or a student (division + own batches). Module 6.
 */
final class TimetableView extends Component
{
    public const MODES = ['faculty', 'room', 'division', 'student'];

    #[Locked]
    public string $mode;

    #[Locked]
    public int $subjectId;

    public function mount(string $mode, int $id): void
    {
        abort_unless(in_array($mode, self::MODES, true), 404);
        $this->mode = $mode;
        $this->subjectId = $id;
        abort_unless($this->allowed(), 403);
    }

    private function allowed(): bool
    {
        /** @var User $user */
        $user = auth()->user();
        $manager = $user->can('timetable.manage');
        $ownFacultyId = $user->faculty()->value('id');

        return match ($this->mode) {
            'faculty' => $manager || $ownFacultyId === $this->subjectId,
            'room' => $manager,
            'division' => $manager || ($ownFacultyId !== null && SubjectAllocation::query()->where('division_id', $this->subjectId)->where('faculty_id', $ownFacultyId)->exists()),
            'student' => $user->can('view', Student::query()->findOrFail($this->subjectId)),
            default => false,
        };
    }

    /** @return array{0: string, 1: Collection<int, TimetableEntry>} title and entries */
    private function load(TimetableService $timetable, ?int $yearId): array
    {
        $today = now()->startOfDay();

        return match ($this->mode) {
            'faculty' => [
                Faculty::query()->with('user:id,name')->findOrFail($this->subjectId)->user->name,
                $timetable->grid(['faculty_id' => $this->subjectId], $yearId, $today),
            ],
            'room' => [
                'Room '.Room::query()->findOrFail($this->subjectId)->name,
                $timetable->grid(['room_id' => $this->subjectId], $yearId, $today),
            ],
            'division' => (function () use ($timetable, $today): array {
                $division = Division::query()->with(['course', 'semester'])->findOrFail($this->subjectId);

                return [$division->label(), $timetable->grid(['division_id' => $division->id], $division->academic_year_id, $today)];
            })(),
            default => (function () use ($timetable, $today): array {
                $student = Student::query()->with(['user:id,name', 'batches:id'])->findOrFail($this->subjectId);

                return [
                    $student->user->name,
                    $student->division_id === null ? new Collection : $timetable->grid(
                        ['division_id' => $student->division_id, 'batch_ids' => $student->batches->pluck('id')->map(fn ($id): int => (int) $id)->all()],
                        null, $today,
                    ),
                ];
            })(),
        };
    }

    public function render(AcademicContext $context, TimetableService $timetable): View
    {
        [$title, $entries] = $this->load($timetable, $context->yearId());

        $minutes = $entries->sum(fn (TimetableEntry $e): int => (int) ((strtotime($e->period->end_time) - strtotime($e->period->start_time)) / 60));

        return view('livewire.timetable.view', [
            'heading' => $title,
            'periods' => Period::query()->where('is_active', true)->orderBy('start_time')->get(),
            'days' => Weekday::cases(),
            'cells' => $entries->groupBy(fn (TimetableEntry $e): string => $e->day_of_week->value.'-'.$e->period_id)->all(),
            'showDivision' => in_array($this->mode, ['faculty', 'room'], true),
            'workload' => $this->mode === 'faculty' ? ['lectures' => $entries->count(), 'hours' => round($minutes / 60, 1)] : null,
        ])->title(__('Timetable').' · '.$title);
    }
}
