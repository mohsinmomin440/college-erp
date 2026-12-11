<?php

declare(strict_types=1);

namespace App\View\Components\Form;

use Illuminate\Contracts\View\View;

final class Select extends Field
{
    /**
     * @param  array<int|string, string>  $options  value => label
     */
    public function __construct(
        string $name,
        public array $options = [],
        public ?string $placeholder = 'Select…',
        ?string $label = null,
        ?string $hint = null,
        bool $required = false,
        ?string $id = null,
    ) {
        parent::__construct($name, $label, $hint, $required, $id);
    }

    public function render(): View
    {
        return view('components.form.select');
    }
}
