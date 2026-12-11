<?php

declare(strict_types=1);

namespace App\Livewire\Dev;

use App\Livewire\Base\BaseForm;

/**
 * Reference implementation of BaseForm (shown on /dev/ui). Persists nothing. Dev only.
 */
final class DemoFormObject extends BaseForm
{
    public string $name = '';

    public string $email = '';

    public string $role = '';

    public string $joined_on = '';

    public string $notes = '';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'role' => ['required', 'in:faculty,accountant'],
            'joined_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function handle(array $validated): array
    {
        return $validated;
    }

    protected function successMessage(): string
    {
        return 'Demo form is valid (nothing was saved).';
    }

    protected function resetAfterSave(): bool
    {
        return true;
    }
}
