<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Status badge. Pass the colour from an Enum's color() so statuses look the same everywhere.
 */
final class Badge extends Component
{
    private const COLORS = [
        'slate' => 'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300',
        'indigo' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20 dark:bg-indigo-500/10 dark:text-indigo-300',
        'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300',
        'rose' => 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-500/10 dark:text-rose-300',
    ];

    public function __construct(public string $color = 'slate') {}

    public function classes(): string
    {
        return 'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset '
            .(self::COLORS[$this->color] ?? self::COLORS['slate']);
    }

    /** @return list<string> */
    public static function colors(): array
    {
        return array_keys(self::COLORS);
    }

    public function render(): View
    {
        return view('components.ui.badge');
    }
}
