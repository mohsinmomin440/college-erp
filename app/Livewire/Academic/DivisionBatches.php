<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Enums\StudentStatus;
use App\Exceptions\Domain\AcademicSetupException;
use App\Models\Batch;
use App\Models\Division;
use App\Models\Student;
use App\Models\User;
use App\Services\Academic\BatchAssignmentService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Bulk student batch assignment within one division (Admin or department HOD).
 */
final class DivisionBatches extends Component
{
    #[Locked]
    public int $divisionId;

    public string $targetBatchId = '';

    public string $filterBatch = 'all';

    public string $search = '';

    /** @var list<int|string> */
    public array $selected = [];

    public ?string $warning = null;

    public function mount(Division $division): void
    {
        $this->authorize('assignBatches', $division);
        $this->divisionId = $division->id;

        $firstActive = $division->batches()->where('is_active', true)->value('id');

        if ($firstActive !== null) {
            $this->targetBatchId = (string) $firstActive;
        }
    }

    public function updatedFilterBatch(): void
    {
        $this->selected = [];
    }

    public function selectVisible(): void
    {
        $division = $this->division();
        $this->authorize('assignBatches', $division);

        $this->selected = $this->filteredStudents($division)
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function assignSelected(BatchAssignmentService $service): void
    {
        $division = $this->division();
        $this->authorize('assignBatches', $division);

        $this->validate([
            'targetBatchId' => [
                'required',
                'integer',
                Rule::exists('batches', 'id')->where('division_id', $this->divisionId)->where('is_active', true),
            ],
        ], [
            'targetBatchId.required' => __('Choose a batch first.'),
        ]);

        $batch = Batch::query()->where('division_id', $this->divisionId)->findOrFail((int) $this->targetBatchId);
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $result = $service->assign($division, $batch, $this->selected, $actor);
        } catch (AcademicSetupException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->selected = [];
        $this->warning = $result['warning'];

        if ($result['warning'] !== null) {
            Toast::warning($result['warning'], $this);
        }

        Toast::success(__('Assigned :count students to :batch.', [
            'count' => $result['assigned'],
            'batch' => $batch->name,
        ]), $this);
    }

    public function clearSelected(BatchAssignmentService $service): void
    {
        $division = $this->division();
        $this->authorize('assignBatches', $division);

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $result = $service->clear($division, $this->selected, $actor);
        } catch (AcademicSetupException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->selected = [];
        $this->warning = $result['warning'];

        if ($result['warning'] !== null) {
            Toast::warning($result['warning'], $this);
        }

        Toast::success(__('Cleared batch assignment for :count students.', ['count' => $result['cleared']]), $this);
    }

    public function render(): View
    {
        $division = $this->division();
        $batches = $division->batches()->withCount('students')->orderBy('name')->get();
        $students = $this->filteredStudents($division);

        $batchOptions = $batches
            ->where('is_active', true)
            ->mapWithKeys(static fn (Batch $b): array => [$b->id => $b->name])
            ->all();

        $filterOptions = [
            'all' => __('All students'),
            'unassigned' => __('Unassigned only'),
        ] + $batches->mapWithKeys(static fn (Batch $b): array => [(string) $b->id => $b->name])->all();

        return view('livewire.academic.division-batches', [
            'division' => $division,
            'batches' => $batches,
            'students' => $students,
            'batchOptions' => $batchOptions,
            'filterOptions' => $filterOptions,
        ])->title(__('Assign batches').' — '.$division->label());
    }

    private function division(): Division
    {
        return Division::query()
            ->with(['course:id,code,name,department_id', 'course.department:id,name', 'semester:id,number', 'academicYear:id,name'])
            ->findOrFail($this->divisionId);
    }

    /** @return Collection<int, Student> */
    private function filteredStudents(Division $division): Collection
    {
        $divisionBatchIds = Batch::query()
            ->where('division_id', $division->id)
            ->pluck('id')
            ->all();

        $search = trim($this->search);

        return Student::query()
            ->where('division_id', $division->id)
            ->whereIn('status', [StudentStatus::Active, StudentStatus::Detained])
            ->with([
                'user:id,name,email',
                'batches' => fn ($q) => $q->whereIn('batches.id', $divisionBatchIds === [] ? [0] : $divisionBatchIds)->orderBy('name'),
            ])
            ->when($this->filterBatch === 'unassigned', function ($q) use ($divisionBatchIds): void {
                if ($divisionBatchIds !== []) {
                    $q->whereDoesntHave('batches', fn ($bq) => $bq->whereIn('batches.id', $divisionBatchIds));
                }
            })
            ->when(is_numeric($this->filterBatch), fn ($q) => $q->whereHas('batches', fn ($bq) => $bq->where('batches.id', (int) $this->filterBatch)))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('enrollment_no', 'like', $like)
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $like));
                });
            })
            ->orderBy('enrollment_no')
            ->get();
    }
}
