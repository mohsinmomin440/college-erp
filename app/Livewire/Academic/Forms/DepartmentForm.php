<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\Department;
use App\Services\Academic\MasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** @extends MasterDataForm<Department> */
final class DepartmentForm extends MasterDataForm
{
    public string $name = '';

    public string $code = '';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'alpha_dash:ascii', Rule::unique('departments', 'code')->ignore($this->recordId())],
        ];
    }

    public function fillFrom(Model $record): void
    {
        $this->name = $record->name;
        $this->code = $record->code;
    }

    protected function handle(array $validated): Department
    {
        $record = $this->record ?? new Department;
        $validated['code'] = mb_strtoupper((string) $validated['code']);

        return app(MasterDataService::class)->save($record, $validated);
    }
}
