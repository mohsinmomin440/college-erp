<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class StatCard extends Component
{
    public function __construct(
        public string $label,
        public string $value,
        public ?string $hint = null,
        public ?float $trend = null,
    ) {}

    public function trendClasses(): string
    {
        return ($this->trend ?? 0) >= 0 ? 'text-emerald-600' : 'text-rose-600';
    }

    public function trendLabel(): ?string
    {
        if ($this->trend === null) {
            return null;
        }

        return ($this->trend >= 0 ? '▲ ' : '▼ ').number_format(abs($this->trend), 1).'%';
    }

    public function render(): View
    {
        return view('components.ui.stat-card');
    }
}
