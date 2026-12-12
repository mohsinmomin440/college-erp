<?php

declare(strict_types=1);

namespace App\Livewire\Assignments;

use App\Exceptions\Domain\DomainException;
use App\Livewire\Assignments\Forms\StudyMaterialForm;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Services\Assignments\StudyMaterialService;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\WithFileUploads;
use LogicException;

/**
 * Staff study material library (/materials):
 * - Admin / HOD: view visible materials and delete as allowed.
 * - Faculty: upload material for own allocated subjects in the current academic year & delete own uploads.
 *
 * @extends BaseDataTable<StudyMaterial>
 */
final class MaterialIndex extends BaseDataTable
{
    use WithFileUploads;

    public const MODAL = 'material-form';

    public StudyMaterialForm $form;

    public function mount(): void
    {
        $this->authorize('viewAny', StudyMaterial::class);
        parent::mount();

        if ($this->sortField === '') {
            $this->sortDirection = 'desc';
        }
    }

    public function create(): void
    {
        $this->authorize('upload', StudyMaterial::class);
        $this->form->clearForm();
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function save(): void
    {
        $this->authorize('upload', StudyMaterial::class);
        $this->authorize('uploadForSubject', [StudyMaterial::class, (int) $this->form->subject_id]);

        try {
            $this->form->submit();
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->dispatch('close-modal', name: self::MODAL);
    }

    public function delete(int $id, StudyMaterialService $materials): void
    {
        $material = StudyMaterial::query()->findOrFail($id);
        $this->authorize('delete', $material);

        try {
            $materials->delete($material, $this->actor());
            Toast::success('Study material deleted.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    protected function query(): Builder
    {
        return StudyMaterial::query()
            ->visibleTo($this->actor())
            ->with(['subject:id,code,name,course_id', 'subject.course:id,code', 'academicYear:id,name', 'upload:id,original_name,size', 'uploader:id,name']);
    }

    protected function columns(): array
    {
        $m = fn (Model $row): StudyMaterial => $row instanceof StudyMaterial ? $row : throw new LogicException;

        return [
            Column::make('title', 'Title')->sortable()->searchable(),
            Column::make('subject', 'Subject')->format(fn (Model $row): string => $m($row)->subject->label()),
            Column::make('academic_year', 'Year')->format(fn (Model $row): string => $m($row)->academicYear->name),
            Column::make('file', 'File')->format(fn (Model $row): string => $m($row)->upload->original_name.' ('.number_format($m($row)->upload->size / 1024, 1).' KB)'),
            Column::make('uploader', 'Uploaded by')->format(fn (Model $row): string => $m($row)->uploader->name),
            Column::make('created_at', 'Uploaded')->sortable()->format(fn (Model $row): string => $m($row)->created_at->format((string) config('erp.formats.date'))),
            Column::make('actions', '')->html()->alignRight()->format(
                fn (Model $row): string => view('livewire.assignments._material-actions', ['material' => $m($row)])->render()
            ),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('subject_id', 'Subject', $this->allocatedSubjectOptions($this->actor(), allVisible: true)),
        ];
    }

    protected function defaultSort(): string
    {
        return 'created_at';
    }

    protected function emptyMessage(): string
    {
        return 'No study material uploaded yet.';
    }

    protected function view(): string
    {
        return 'livewire.assignments.materials';
    }

    protected function title(): string
    {
        return 'Study Materials';
    }

    /** @return array<string, mixed> */
    protected function extraViewData(): array
    {
        $actor = $this->actor();

        return [
            'modal' => self::MODAL,
            'canUpload' => $actor->can('upload', StudyMaterial::class),
            'uploadSubjectOptions' => $actor->can('upload', StudyMaterial::class)
                ? $this->allocatedSubjectOptions($actor, allVisible: false)
                : [],
        ];
    }

    /** @return array<int, string> */
    private function allocatedSubjectOptions(User $actor, bool $allVisible): array
    {
        if ($allVisible) {
            return StudyMaterial::query()
                ->visibleTo($actor)
                ->with('subject:id,code,name')
                ->get(['subject_id'])
                ->mapWithKeys(fn (StudyMaterial $row): array => [$row->subject->id => $row->subject->label()])
                ->sort()
                ->all();
        }

        $yearId = AcademicYear::current()?->id;
        $facultyId = $actor->faculty()->value('id');

        if ($yearId === null || $facultyId === null) {
            return [];
        }

        $subjectIds = SubjectAllocation::query()
            ->where('academic_year_id', $yearId)
            ->where('faculty_id', $facultyId)
            ->pluck('subject_id')
            ->unique()
            ->all();

        return Subject::query()
            ->whereIn('id', $subjectIds === [] ? [0] : $subjectIds)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Subject $s): array => [$s->id => $s->label()])
            ->all();
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
