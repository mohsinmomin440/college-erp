<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Actions\Academic\CloneYearAction;
use App\DTOs\CloneYearResult;
use App\Exceptions\Domain\DomainException;
use App\Models\AcademicYear;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * "Clone year": preview (dry run) first, then copy divisions, batches and
 * subject allocations from one academic year into another.
 */
final class CloneYear extends Component
{
    public string $from_year_id = '';

    public string $to_year_id = '';

    /** @var array<string, int|bool>|null last preview/result, for display */
    public ?array $result = null;

    public function mount(): void
    {
        $this->authorize('manage', AcademicYear::class);

        $years = array_keys(AcademicYear::options());

        // Default: newest year as target, the one before it as source.
        if ($years !== []) {
            $this->to_year_id = (string) $years[0];
            $this->from_year_id = (string) ($years[1] ?? '');
        }
    }

    public function updated(): void
    {
        $this->result = null;
    }

    public function preview(): void
    {
        $this->run(dryRun: true);
    }

    public function cloneYear(): void
    {
        $this->run(dryRun: false);
    }

    private function run(bool $dryRun): void
    {
        $this->authorize('manage', AcademicYear::class);

        $this->validate([
            'from_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')],
            'to_year_id' => ['required', 'integer', 'different:from_year_id', Rule::exists('academic_years', 'id')],
        ], ['to_year_id.different' => 'Choose two different academic years.']);

        $from = AcademicYear::query()->findOrFail((int) $this->from_year_id);
        $to = AcademicYear::query()->findOrFail((int) $this->to_year_id);

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $result = app(CloneYearAction::class)->execute($from, $to, $actor, $dryRun);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->result = (array) $result;

        if (! $dryRun) {
            Toast::success($this->summary($result), $this);
        }
    }

    private function summary(CloneYearResult $r): string
    {
        return $r->changesAnything()
            ? sprintf('Copied %d divisions, %d batches and %d allocations.', $r->divisionsCreated, $r->batchesCreated, $r->allocationsCreated)
            : 'Nothing new to copy: the target year already has everything.';
    }

    public function render(): View
    {
        return view('livewire.academic.clone-year', [
            'years' => AcademicYear::options(),
        ])->title('Clone Academic Year');
    }
}
