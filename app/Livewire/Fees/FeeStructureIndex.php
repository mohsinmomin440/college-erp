<?php

declare(strict_types=1);

namespace App\Livewire\Fees;

use App\Actions\Fees\GenerateInvoicesAction;
use App\Exceptions\Domain\DomainException;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\FeeStructure;
use App\Services\Fees\FeeSetupService;
use App\Support\AcademicContext;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * Fee structures of a year, with "Generate invoices" (preview → confirm).
 *
 * @extends BaseDataTable<FeeStructure>
 */
final class FeeStructureIndex extends BaseDataTable
{
    public const MODAL = 'generate-invoices';

    #[Locked]
    public ?int $generatingId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', FeeStructure::class);
        parent::mount();
        $this->filters['academic_year_id'] ??= (string) app(AcademicContext::class)->yearId();
    }

    public function preview(int $id): void
    {
        $this->authorize('create', FeeStructure::class);
        $this->generatingId = $this->find($id)->id;
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function generate(GenerateInvoicesAction $invoices): void
    {
        $this->authorize('create', FeeStructure::class);
        $structure = $this->find((int) $this->generatingId);

        if (! $structure->is_active) {
            Toast::error('Activate the structure before generating invoices.', $this);

            return;
        }

        $result = $invoices->forStructure($structure);
        $this->generatingId = null;
        $this->dispatch('close-modal', name: self::MODAL);
        Toast::success($result['created'].' invoice(s) generated; '.$result['skipped'].' already had one.', $this);
    }

    public function delete(int $id, FeeSetupService $setup): void
    {
        $structure = $this->find($id);
        $this->authorize('delete', $structure);

        try {
            $setup->delete($structure);
            Toast::success('Fee structure deleted.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    private function find(int $id): FeeStructure
    {
        return FeeStructure::query()->with(['course', 'semester', 'items', 'installments'])->findOrFail($id);
    }

    protected function query(): Builder
    {
        return FeeStructure::query()->with(['course:id,code', 'semester:id,number', 'items', 'academicYear:id,name'])->withCount(['installments', 'invoices']);
    }

    protected function columns(): array
    {
        $s = fn (Model $m): FeeStructure => $m instanceof FeeStructure ? $m : throw new LogicException;

        return [
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('scope', 'Applies to')->format(fn (Model $m): string => $s($m)->label()),
            Column::make('total', 'Total')->alignRight()->format(fn (Model $m): string => $s($m)->total()->format()),
            Column::make('installments_count', 'Installments')->alignRight(),
            Column::make('invoices_count', 'Invoices')->alignRight(),
            Column::make('is_active', 'Status')->html()->format(fn (Model $m): string => view('partials.badge', [
                'color' => $s($m)->is_active ? 'emerald' : 'slate', 'text' => $s($m)->is_active ? 'Active' : 'Inactive',
            ])->render()),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $m): string => view('livewire.fees._structure-actions', ['structure' => $s($m)])->render()),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('academic_year_id', 'Year', AcademicYear::options()),
            Filter::make('course_id', 'Course', Course::query()->orderBy('code')->pluck('code', 'id')->all()),
        ];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function emptyMessage(): string
    {
        return 'No fee structures for this year yet.';
    }

    protected function view(): string
    {
        return 'livewire.fees.structures';
    }

    /** @return array<string, mixed> */
    protected function extraViewData(): array
    {
        $structure = $this->generatingId !== null ? $this->find($this->generatingId) : null;

        return [
            'modal' => self::MODAL,
            'generating' => $structure,
            'preview' => $structure !== null ? app(GenerateInvoicesAction::class)->preview($structure) : null,
        ];
    }

    protected function title(): string
    {
        return 'Fee structures';
    }
}
