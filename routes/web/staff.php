<?php

declare(strict_types=1);

use App\Livewire\Staff\StaffCreate;
use App\Livewire\Staff\StaffEdit;
use App\Livewire\Staff\StaffImport;
use App\Livewire\Staff\StaffIndex;
use App\Livewire\Staff\StaffShow;
use Illuminate\Support\Facades\Route;

// Shared by Admin (college-wide) and HOD (own department) — scoped by visibleTo + UserPolicy.
Route::prefix('staff')->name('staff.')->group(function (): void {
    Route::livewire('/', StaffIndex::class)->middleware('permission:staff.manage')->name('index');
    Route::livewire('/create', StaffCreate::class)->middleware('permission:staff.manage')->name('create');
    Route::livewire('/import', StaffImport::class)->middleware('permission:staff.manage')->name('import');
    // view: the user themself or staff.manage within scope (UserPolicy@view).
    Route::livewire('/{user}', StaffShow::class)->whereNumber('user')->name('show');
    Route::livewire('/{user}/edit', StaffEdit::class)->whereNumber('user')->middleware('permission:staff.manage')->name('edit');
});
