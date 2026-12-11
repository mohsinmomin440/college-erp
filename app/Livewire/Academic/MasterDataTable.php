<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Contracts\HasDependents;
use App\Exceptions\Domain\DomainException;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Models\User;
use App\Services\Academic\MasterDataService;
use App\Support\AcademicContext;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * List page for one kind of Academic Setup record, with a create/edit modal,
 * delete (blocked while in use) and activate/deactivate. Subclasses add
 * `public XForm $form;` and define modelClass(), form(), query(), columns().
 * Every action re-loads the record through query() (scoped) and authorizes it.
 *
 * @template TModel of Model&HasDependents
 *
 * @extends BaseDataTable<TModel>
 */
abstract class MasterDataTable extends BaseDataTable
{
    public const MODAL = 'master-data-form';

    #[Locked]
    public ?int $editingId = null;

    /** @return class-string<TModel> */
    abstract protected function modelClass(): string;

    /** @return MasterDataForm<TModel> */
    abstract protected function form(): MasterDataForm;

    /** Singular noun for buttons and headings, e.g. "course". */
    abstract protected function noun(): string;

    abstract protected function description(): string;

    /** Blade partial with the form fields (inside the modal). */
    abstract protected function formView(): string;

    /**
     * Options etc. for the form partial.
     *
     * @return array<string, mixed>
     */
    protected function formData(): array
    {
        return [];
    }

    /** Whether rows have an is_active flag (adds Activate/Deactivate). */
    protected function hasActiveFlag(): bool
    {
        return true;
    }

    /** Extra row-action buttons (Blade partial name) or null. */
    protected function extraRowActionsView(): ?string
    {
        return null;
    }

    public function mount(): void
    {
        $this->authorize('viewAny', $this->modelClass());
        parent::mount();
    }

    public function create(): void
    {
        $this->authorize('create', $this->modelClass());

        $this->editingId = null;
        $this->form()->reset();
        $this->form()->defaults();
        $this->resetValidation();
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function edit(int $id): void
    {
        $record = $this->findRecord($id);
        $this->authorize('update', $record);

        $this->editingId = $id;
        $this->form()->reset();
        $this->form()->fillFrom($record);
        $this->resetValidation();
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function save(): void
    {
        $record = $this->editingId === null ? null : $this->findRecord($this->editingId);
        $record === null
            ? $this->authorize('create', $this->modelClass())
            : $this->authorize('update', $record);

        try {
            $this->form()->submitFor($record);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->editingId = null;
        $this->dispatch('close-modal', name: self::MODAL);
    }

    public function delete(int $id): void
    {
        $record = $this->findRecord($id);
        $this->authorize('delete', $record);

        try {
            app(MasterDataService::class)->delete($record);
            Toast::success(ucfirst($this->noun()).' deleted.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function toggleActive(int $id): void
    {
        abort_unless($this->hasActiveFlag(), 404);

        $record = $this->findRecord($id);
        $this->authorize('update', $record);
        $active = ! $record->getAttribute('is_active');

        try {
            app(MasterDataService::class)->setActive($record, $active);
            Toast::success(ucfirst($this->noun()).($active ? ' activated.' : ' deactivated.'), $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    /**
     * @return TModel
     */
    protected function findRecord(int $id): Model
    {
        $record = $this->query()->whereKey($id)->first();
        abort_if($record === null, 404);

        return $record;
    }

    protected function view(): string
    {
        return 'livewire.academic.master-table';
    }

    protected function extraViewData(): array
    {
        return [
            'noun' => $this->noun(),
            'description' => $this->description(),
            'formView' => $this->formView(),
            'modelClass' => $this->modelClass(),
            'modal' => self::MODAL,
            'editing' => $this->editingId !== null,
            ...$this->formData(),
        ];
    }

    protected function statusColumn(): Column
    {
        return Column::make('is_active', 'Status')->html()->format(fn (Model $row): string => view('partials.badge', [
            'color' => $row->getAttribute('is_active') ? 'emerald' : 'slate',
            'text' => $row->getAttribute('is_active') ? 'Active' : 'Inactive',
        ])->render());
    }

    protected function actionsColumn(): Column
    {
        return Column::make('actions', '')->html()->alignRight()->format(fn (Model $row): string => view('livewire.academic._row-actions', [
            'row' => $row,
            'noun' => $this->noun(),
            'hasActiveFlag' => $this->hasActiveFlag(),
            'extraView' => $this->extraRowActionsView(),
        ])->render());
    }

    /** Academic year the page starts on: the year being viewed (AcademicContext). */
    protected function contextYearId(): ?int
    {
        return app(AcademicContext::class)->yearId();
    }

    protected function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
