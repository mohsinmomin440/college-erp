<?php

declare(strict_types=1);

namespace App\Livewire\Academic\Forms;

use App\Models\SubjectAllocation;
use App\Services\Academic\SubjectAllocationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Consistency (subject of the division's semester, batch of the division) is checked in SubjectAllocationService.
 *
 * @extends MasterDataForm<SubjectAllocation>
 */
final class SubjectAllocationForm extends MasterDataForm
{
    public string $division_id = '';

    public string $subject_id = '';

    public string $batch_id = '';

    public string $faculty_id = '';

    public function rules(): array
    {
        return [
            'division_id' => ['required', 'integer', Rule::exists('divisions', 'id')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'batch_id' => ['nullable', 'integer', Rule::exists('batches', 'id')->where('division_id', (int) $this->division_id)],
            'faculty_id' => ['required', 'integer', Rule::exists('faculties', 'id')->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['batch_id.exists' => 'Pick a batch of the selected division.'];
    }

    public function fillFrom(Model $record): void
    {
        $this->division_id = (string) $record->division_id;
        $this->subject_id = (string) $record->subject_id;
        $this->batch_id = (string) ($record->batch_id ?? '');
        $this->faculty_id = (string) $record->faculty_id;
    }

    protected function handle(array $validated): SubjectAllocation
    {
        $record = $this->record;

        return app(SubjectAllocationService::class)->save($record, [
            'division_id' => (int) $validated['division_id'],
            'subject_id' => (int) $validated['subject_id'],
            'batch_id' => self::nullable($validated['batch_id'] ?? ''),
            'faculty_id' => (int) $validated['faculty_id'],
        ]);
    }

    protected function successMessage(): string
    {
        return $this->record === null ? 'Subject allocated.' : 'Allocation saved.';
    }
}
