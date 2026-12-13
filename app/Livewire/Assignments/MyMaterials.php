<?php

declare(strict_types=1);

namespace App\Livewire\Assignments;

use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Student study material library (/materials/me): lists files for the student's enrolled semester & year.
 */
final class MyMaterials extends Component
{
    use WithPagination;

    #[Url]
    public string $subject_id = '';

    #[Url]
    public string $search = '';

    public function updatedSubjectId(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize('viewAny', StudyMaterial::class);

        /** @var User $actor */
        $actor = auth()->user();
        abort_unless($actor->can('assignments.submit'), 403);

        $baseQuery = StudyMaterial::query()
            ->visibleTo($actor)
            ->with(['subject:id,code,name', 'academicYear:id,name', 'upload:id,original_name,size', 'uploader:id,name']);

        $subjects = (clone $baseQuery)
            ->get()
            ->mapWithKeys(fn (StudyMaterial $m): array => [$m->subject->id => $m->subject->label()])
            ->sort()
            ->all();

        $materials = $baseQuery
            ->when($this->subject_id !== '', fn ($q) => $q->where('subject_id', (int) $this->subject_id))
            ->when(trim($this->search) !== '', fn ($q) => $q->where('title', 'like', '%'.trim($this->search).'%'))
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('livewire.assignments.my-materials', [
            'materials' => $materials,
            'subjects' => $subjects,
        ])->title(__('Study Materials'));
    }
}
