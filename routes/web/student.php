<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('student')->name('student.')->middleware('role:student')->group(function (): void {
    Route::view('/dashboard', 'dashboards.student')->name('dashboard');
});
