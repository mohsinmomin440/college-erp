<?php

declare(strict_types=1);

use App\Enums\RoleName;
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
        ->not->toContain('Fees', 'Timetable');
});

/** A one-group menu with test-only items, so these tests do not follow the real menu. */
function fakeNavigation(array $items): void
{
    Route::get('/nav-test', fn () => 'ok')->name('nav.test');
    Route::getRoutes()->refreshNameLookups();
    config(['navigation' => [['group' => 'Test', 'items' => $items]]]);
}

it('hides permission-protected items from users without the permission', function () {
    fakeNavigation([['label' => 'Protected', 'route' => 'nav.test', 'permission' => 'nav.test.view']]);
    $user = User::factory()->create();

    expect(navLabels(null))->not->toContain('Protected')
        ->and(navLabels($user))->not->toContain('Protected');

    Gate::define('nav.test.view', fn () => true);

    expect(navLabels($user))->toContain('Protected');
});

it('shows role-limited items only to the active role', function () {
    seedRoles();
    fakeNavigation([['label' => 'My Children', 'route' => 'nav.test', 'permission' => null, 'roles' => ['parent']]]);

    expect(navLabels(userWithRole(RoleName::Parent)))->toContain('My Children')
        ->and(navLabels(userWithRole(RoleName::Admin)))->not->toContain('My Children')
        ->and(navLabels(null))->not->toContain('My Children');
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
