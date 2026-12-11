<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('faculty')->name('faculty.')->middleware('role:faculty')->group(function (): void {
    Route::view('/dashboard', 'dashboards.faculty')->name('dashboard');
});
