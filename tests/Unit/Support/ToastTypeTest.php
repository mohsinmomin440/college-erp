<?php

declare(strict_types=1);

use App\Enums\ToastType;

it('has a label and colour for every type', function (ToastType $type) {
    expect($type->label())->not->toBeEmpty()
        ->and($type->color())->toContain('bg-');
})->with(ToastType::cases());
