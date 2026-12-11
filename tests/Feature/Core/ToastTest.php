<?php

declare(strict_types=1);

use App\Support\Toast;

it('flashes toasts to the session for the next request', function () {
    Toast::success('Saved');
    Toast::error('Failed');
    Toast::warning('Careful');
    Toast::info('FYI');

    expect(Toast::flashed())->toBe([
        ['type' => 'success', 'message' => 'Saved'],
        ['type' => 'error', 'message' => 'Failed'],
        ['type' => 'warning', 'message' => 'Careful'],
        ['type' => 'info', 'message' => 'FYI'],
    ]);
});

it('renders flashed toasts on the next page', function () {
    $this->withSession([Toast::SESSION_KEY => [['type' => 'success', 'message' => 'Profile updated']]])
        ->get('/login')
        ->assertOk()
        ->assertSee('Profile updated');
});
