<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class Card extends Component
{
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public bool $padded = true,
    ) {}

    public function render(): View
    {
        return view('components.ui.card');
    }
}
