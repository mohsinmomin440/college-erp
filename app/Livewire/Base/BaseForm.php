<?php

declare(strict_types=1);

namespace App\Livewire\Base;

use App\Exceptions\Domain\DomainException;
use App\Support\Toast;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Base Livewire form object for every create/edit page.
 *
 * Subclasses declare public properties, rules() and handle(). handle() receives
 * only validated data and must delegate to a Service/Action (no business logic here).
 *
 *   public function save(): void { $this->form->submit(); }
 */
abstract class BaseForm extends Form
{
    /**
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    /**
     * Persist through a Service/Action.
     *
     * @param  array<string, mixed>  $validated
     */
    abstract protected function handle(array $validated): mixed;

    protected function successMessage(): string
    {
        return 'Saved successfully.';
    }

    /** Clear the fields after a successful save (create forms). */
    protected function resetAfterSave(): bool
    {
        return false;
    }

    /**
     * Validate → handle → toast. Returns whatever handle() returns.
     *
     * @throws ValidationException
     * @throws DomainException business-rule violations raised by the Service/Action
     */
    public function submit(): mixed
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validate();

        $result = $this->handle($validated);

        if ($this->resetAfterSave()) {
            $this->reset();
        }

        Toast::success($this->successMessage(), $this->getComponent());

        return $result;
    }
}
