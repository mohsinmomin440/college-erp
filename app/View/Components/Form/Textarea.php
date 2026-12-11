<?php

declare(strict_types=1);

namespace App\View\Components\Form;

use Illuminate\Contracts\View\View;

final class Textarea extends Field
{
    public function render(): View
    {
        return view('components.form.textarea');
    }
}
