<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use ReflectionClass;

arch('no debug helpers are left in application code')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('application classes declare strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('controllers delegate database queries to services and actions')
    ->expect('App\Http\Controllers')
    ->not->toUse(['Illuminate\Support\Facades\DB']);

arch('services and actions do not depend on Livewire or HTTP requests')
    ->expect(['App\Services', 'App\Actions'])
    ->not->toUse(['Livewire', 'Illuminate\Http\Request']);

it('declares explicit fillable attributes and never uses empty guarded on any Eloquent model', function (): void {
    $modelFiles = File::allFiles(app_path('Models'));
    $checked = 0;

    foreach ($modelFiles as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $relative = str_replace(['/', '\\', '.php'], ['\\', '\\', ''], $file->getRelativePathname());
        $class = 'App\\Models\\'.$relative;

        if (! class_exists($class)) {
            continue;
        }

        $reflection = new ReflectionClass($class);

        if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
            continue;
        }

        /** @var Model $instance */
        $instance = new $class;

        expect($instance->getGuarded())
            ->not->toBe([], "{$class} must not set \$guarded = []")
            ->and($instance->getFillable())
            ->not->toBe([], "{$class} must explicitly list fillable attributes.");

        $checked++;
    }

    expect($checked)->toBeGreaterThan(20);
});
