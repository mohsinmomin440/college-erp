<?php

declare(strict_types=1);

namespace App\View\Components\Form;

use Illuminate\Support\ViewErrorBag;
use Illuminate\View\Component;

/**
 * Shared label / hint / error handling for every form control.
 * `name` is the validation key, e.g. "form.email" for a Livewire form object.
 */
abstract class Field extends Component
{
    public function __construct(
        public string $name,
        public ?string $label = null,
        public ?string $hint = null,
        public bool $required = false,
        public ?string $id = null,
    ) {
        $this->id ??= 'f-'.str_replace(['.', '[', ']'], '-', $name);
    }

    public function error(): ?string
    {
        /** @var ViewErrorBag|null $errors */
        $errors = view()->shared('errors');

        return $errors?->first($this->name) ?: null;
    }

    public function controlClasses(): string
    {
        return 'block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset '
            .'focus:ring-2 focus:ring-inset focus:ring-indigo-600 disabled:bg-slate-50 dark:bg-slate-900 dark:text-slate-100 '
            .($this->error() !== null ? 'ring-rose-500' : 'ring-slate-300 dark:ring-slate-700');
    }
}
