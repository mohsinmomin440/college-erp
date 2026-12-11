<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('parent')->name('parent.')->middleware('role:parent')->group(function (): void {
    Route::view('/dashboard', 'dashboards.parent')->name('dashboard');
});
