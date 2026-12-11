<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\Batch;
use App\Services\Academic\MasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Batch> */
final class BatchForm extends MasterDataForm
{
    public string $division_id = '';

    public string $name = '';

    public function rules(): array
    {
        return [
            'division_id' => ['required', 'integer', Rule::exists('divisions', 'id')],
            'name' => ['required', 'string', 'max:20',
                Rule::unique('batches', 'name')->where('division_id', (int) $this->division_id)->ignore($this->recordId())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.unique' => 'This division already has a batch with that name.'];
    }

    public function fillFrom(Model $record): void
    {
        $this->division_id = (string) $record->division_id;
        $this->name = $record->name;
    }

    protected function handle(array $validated): Batch
    {
        $record = $this->record ?? new Batch;
        $validated['name'] = mb_strtoupper(trim((string) $validated['name']));

        return app(MasterDataService::class)->save($record, $validated);
    }
}
