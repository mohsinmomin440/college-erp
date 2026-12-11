<?php

declare(strict_types=1);

namespace App\Livewire\Fees\Forms;

use App\Livewire\Academic\Forms\MasterDataForm;
use App\Models\FeeHead;
use App\Services\Academic\MasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<FeeHead> */
final class FeeHeadForm extends MasterDataForm
{
    public string $name = '';

    public bool $is_refundable = false;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('fee_heads', 'name')->ignore($this->recordId())],
            'is_refundable' => ['boolean'],
        ];
    }

    public function fillFrom(Model $record): void
    {
        $this->name = $record->name;
        $this->is_refundable = (bool) $record->is_refundable;
    }

    protected function handle(array $validated): FeeHead
    {
        return app(MasterDataService::class)->save($this->record ?? new FeeHead, $validated);
    }
}
