<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('hod')->name('hod.')->middleware('role:hod')->group(function (): void {
    Route::view('/dashboard', 'dashboards.hod')->name('dashboard');
});
