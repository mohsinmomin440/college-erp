<?php

declare(strict_types=1);

namespace App\Livewire\Fees;

use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Academic\MasterDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Fees\Forms\FeeHeadForm;
use App\Models\FeeHead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Fee heads (Tuition, Exam, Library, Lab, Transport…): reuses the master-data
 * table — deleted only when unused, otherwise deactivated.
 *
 * @extends MasterDataTable<FeeHead>
 */
final class FeeHeadIndex extends MasterDataTable
{
    public FeeHeadForm $form;

    protected function modelClass(): string
    {
        return FeeHead::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return FeeHead::query();
    }

    protected function columns(): array
    {
        return [
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('is_refundable', 'Refundable')->format(fn (Model $h): string => $h->getAttribute('is_refundable') ? 'Yes' : 'No'),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function noun(): string
    {
        return 'fee head';
    }

    protected function description(): string
    {
        return 'Kinds of fees used in fee structures. Whether a head is refundable is shown when a refund is requested.';
    }

    protected function formView(): string
    {
        return 'livewire.fees.forms.head';
    }

    protected function title(): string
    {
        return 'Fee heads';
    }
}
