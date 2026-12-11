<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Plain styled table shell: <x-ui.table><x-slot:head>…</x-slot:head> rows… </x-ui.table>.
 */
final class Table extends Component
{
    public function __construct(public bool $striped = true) {}

    public function render(): View
    {
        return view('components.ui.table');
    }
}
