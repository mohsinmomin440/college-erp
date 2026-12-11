<?php

declare(strict_types=1);

namespace App\View\Components\Layout;

use App\Support\Navigation;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class Sidebar extends Component
{
    /** @var list<array{group: string|null, items: list<array{label: string, route: string, icon: string, active: bool}>}> */
    public array $groups;

    public function __construct(Navigation $navigation)
    {
        $this->groups = $navigation->for(auth()->user());
    }

    public function render(): View
    {
        return view('components.layout.sidebar');
    }
}
