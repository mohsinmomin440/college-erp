<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Navigation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

function navLabels(?User $user): array
{
    return collect(app(Navigation::class)->for($user))
        ->flatMap(fn (array $group) => array_column($group['items'], 'label'))
        ->all();
}

it('shows only items whose routes exist', function () {
    expect(navLabels(null))->toContain('Dashboard', 'UI Kit')
        ->not->toContain('Students', 'Fees');
});

it('hides permission-protected items from users without the permission', function () {
    Route::get('/students', fn () => 'ok')->name('students.index');
    Route::getRoutes()->refreshNameLookups();
    $user = User::factory()->create();

    expect(navLabels(null))->not->toContain('Students')
        ->and(navLabels($user))->not->toContain('Students');

    Gate::define('students.manage', fn () => true);

    expect(navLabels($user))->toContain('Students');
});

it('marks the current route as active and drops empty groups', function () {
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk();

    $groups = app(Navigation::class)->for(null);

    expect($groups[0]['items'][0])->toMatchArray(['route' => 'dashboard', 'active' => true])
        ->and(array_column($groups, 'group'))->not->toContain('Finance');
});

it('hides environment-restricted items outside their environment', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(navLabels(null))->not->toContain('UI Kit');
});
