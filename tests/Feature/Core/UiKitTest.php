<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

it('renders the dashboard inside the layout for a signed-in user', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertSee(config('app.name'))
        ->assertSee('Dashboard');
});

it('renders every reusable component on /dev/ui', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dev/ui')
        ->assertOk()
        ->assertSee(['Buttons', 'Badges', 'Form controls', 'Data table', 'Static table', 'Empty state', 'Modal, confirm & toast'])
        ->assertSee('₹12,34,567.89')
        ->assertSee('₹45,000.00')
        ->assertSeeLivewire('dev.demo-form')
        ->assertSeeLivewire('dev.demo-table');
});

it('requires login for /dev/ui', function () {
    $this->get('/dev/ui')->assertRedirect('/login');
});

it('prevents lazy loading outside production', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();
});
