<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Confirmation dialog for destructive actions. The confirm button's wire:click
 * is passed as `action`, e.g. <x-ui.confirm name="delete-1" action="delete(1)" />.
 */
final class Confirm extends Component
{
    public function __construct(
        public string $name,
        public string $title = 'Are you sure?',
        public string $message = 'This action cannot be undone.',
        public string $confirmLabel = 'Confirm',
        public ?string $action = null,
        public string $variant = 'danger',
    ) {}

    public function render(): View
    {
        return view('components.ui.confirm');
    }
}
