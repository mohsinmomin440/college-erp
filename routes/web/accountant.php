<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('accountant')->name('accountant.')->middleware('role:accountant')->group(function (): void {
    Route::view('/dashboard', 'dashboards.accountant')->name('dashboard');
});
