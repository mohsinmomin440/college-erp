<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class EmptyState extends Component
{
    public function __construct(
        public string $title = 'Nothing here yet',
        public ?string $description = null,
    ) {}

    public function render(): View
    {
        return view('components.ui.empty-state');
    }
}
