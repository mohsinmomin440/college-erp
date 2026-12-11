<?php

declare(strict_types=1);

use App\Livewire\Dev\DemoForm;
use Livewire\Livewire;

it('validates the form object and shows field errors', function () {
    Livewire::test(DemoForm::class)
        ->set('form.email', 'not-an-email')
        ->set('form.role', 'superadmin')
        ->call('save')
        ->assertHasErrors(['form.name' => 'required', 'form.email' => 'email', 'form.role' => 'in'])
        ->assertNotDispatched('toast');
});

it('saves, toasts success and resets the fields', function () {
    Livewire::test(DemoForm::class)
        ->set('form.name', 'Asha Patel')
        ->set('form.email', 'asha@example.test')
        ->set('form.role', 'faculty')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success', message: 'Demo form is valid (nothing was saved).')
        ->assertSet('form.name', '');
});

it('renders the error message under the field', function () {
    Livewire::test(DemoForm::class)
        ->call('save')
        ->assertSee('The name field is required.');
});
