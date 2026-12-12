<?php

declare(strict_types=1);

use App\Livewire\Admin\Roles\RoleEdit;
use App\Livewire\Admin\Roles\RoleIndex;
use App\Livewire\Admin\Roles\UserRoles;
use App\Livewire\Dashboards\AdminDashboard;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/dashboard', AdminDashboard::class)
        ->middleware('role:super-admin|admin')
        ->name('dashboard');

    Route::middleware('permission:roles.manage')->group(function (): void {
        Route::livewire('/roles', RoleIndex::class)->name('roles.index');
        Route::livewire('/roles/create', RoleEdit::class)->name('roles.create');
        Route::livewire('/roles/{role}/edit', RoleEdit::class)->whereNumber('role')->name('roles.edit');
        Route::livewire('/users/{user}/roles', UserRoles::class)->whereNumber('user')->name('users.roles');
    });
});
