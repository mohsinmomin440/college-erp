<?php

declare(strict_types=1);

namespace App\Livewire\Students;

use App\Actions\Students\PromoteStudentsAction;
use App\Exceptions\Domain\DomainException;
use App\Models\Division;
use App\Models\Student;
use App\Models\User;
use App\Support\AcademicContext;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Semester-end promotion: preview (dry run) → confirm (Module 5). */
final class StudentPromote extends Component
{
    public string $from_division_id = '';

    public string $to_division_id = '';

    /** @var array<int, int|string> student ids marked detained (as sent by the checkboxes) */
    public array $detained = [];

    /** @var array{dry_run: bool, rows: list<array{student_id: int, enrollment_no: string, name: string, outcome: string}>, promote: int, detain: int, pass_out: int}|null */
    public ?array $result = null;

    public function mount(): void
    {
        $this->authorize('manage', Student::class);
    }

    public function updatedFromDivisionId(): void
    {
        $this->reset('to_division_id', 'detained', 'result');
    }

    public function updatedToDivisionId(): void
    {
        $this->result = null;
    }

    public function updatedDetained(): void
    {
        $this->result = null; // the preview must match what will be run
    }

    public function preview(PromoteStudentsAction $promote): void
    {
        $this->runPromotion($promote, dryRun: true);
    }

    public function promote(PromoteStudentsAction $promote): void
    {
        if ($this->result === null || ! $this->result['dry_run']) {
            Toast::error('Preview the promotion first.', $this);

            return;
        }

        $this->runPromotion($promote, dryRun: false);
    }

    private function runPromotion(PromoteStudentsAction $promote, bool $dryRun): void
    {
        $this->authorize('manage', Student::class);
        $this->validate([
            'from_division_id' => ['required', 'integer', Rule::exists('divisions', 'id')],
            'to_division_id' => ['nullable', 'integer', Rule::exists('divisions', 'id')],
            'detained' => ['array'],
            'detained.*' => ['integer'],
        ]);

        /** @var User $actor */
        $actor = auth()->user();
        $from = Division::query()->findOrFail((int) $this->from_division_id);
        $to = $this->to_division_id === '' ? null : Division::query()->findOrFail((int) $this->to_division_id);

        try {
            $result = $promote->execute($from, $to, array_values(array_map('intval', $this->detained)), $actor, $dryRun);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->result = $result->toArray();

        if (! $dryRun) {
            Toast::success("Done: {$result->count('promote')} promoted, {$result->count('pass_out')} passed out, {$result->count('detain')} detained.", $this);
        }
    }

    public function render(AcademicContext $context, PromoteStudentsAction $promote): View
    {
        $from = $this->from_division_id === '' ? null : Division::query()->with(['semester', 'academicYear'])->find((int) $this->from_division_id);

        return view('livewire.students.promote', [
            'divisions' => Division::options($context->yearId()),
            'targets' => $from === null ? [] : $promote->targets($from)
                ->mapWithKeys(fn (Division $d): array => [$d->id => $d->label().' ('.$d->academicYear->name.')'])->all(),
            'lastSemester' => $from !== null && $promote->isLastSemester($from),
            'students' => $from === null ? collect() : Student::query()->with('user:id,name')
                ->where('division_id', $from->id)->whereIn('status', ['active', 'detained'])->orderBy('enrollment_no')->get(),
        ])->title('Promote students');
    }
}
