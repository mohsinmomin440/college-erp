<?php

declare(strict_types=1);

namespace App\Livewire\Dev;

use Illuminate\Contracts\View\View;
use Livewire\Component;

final class DemoForm extends Component
{
    public DemoFormObject $form;

    public function save(): void
    {
        $this->form->submit();
    }

    public function render(): View
    {
        return view('livewire.dev.demo-form');
    }
}
