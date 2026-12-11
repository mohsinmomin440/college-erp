<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Accessible modal. Open with: $dispatch('open-modal', 'name'); close: $dispatch('close-modal', 'name').
 * From a Livewire component: $this->dispatch('open-modal', name: 'name').
 */
final class Modal extends Component
{
    private const WIDTHS = ['sm' => 'sm:max-w-sm', 'md' => 'sm:max-w-md', 'lg' => 'sm:max-w-lg', 'xl' => 'sm:max-w-xl', '2xl' => 'sm:max-w-2xl'];

    public function __construct(
        public string $name,
        public ?string $title = null,
        public string $maxWidth = 'lg',
    ) {}

    public function widthClass(): string
    {
        return self::WIDTHS[$this->maxWidth] ?? self::WIDTHS['lg'];
    }

    public function render(): View
    {
        return view('components.ui.modal');
    }
}
