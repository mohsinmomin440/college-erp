<?php

declare(strict_types=1);

namespace App\View\Components\Ui;

use App\Enums\ToastType;
use App\Support\Toast as ToastHelper;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Renders flashed toasts and listens for the Livewire "toast" browser event.
 */
final class Toast extends Component
{
    /**
     * @return list<array{type: string, message: string}>
     */
    public function initial(): array
    {
        return ToastHelper::flashed();
    }

    /**
     * @return array<string, string>
     */
    public function colors(): array
    {
        $colors = [];

        foreach (ToastType::cases() as $type) {
            $colors[$type->value] = $type->color();
        }

        return $colors;
    }

    public function event(): string
    {
        return ToastHelper::EVENT;
    }

    public function render(): View
    {
        return view('components.ui.toast');
    }
}
