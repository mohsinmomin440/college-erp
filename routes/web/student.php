<?php

declare(strict_types=1);

use App\Livewire\Dashboards\StudentDashboard;
use Illuminate\Support\Facades\Route;

Route::prefix('student')->name('student.')->middleware('role:student')->group(function (): void {
    Route::get('/dashboard', StudentDashboard::class)->name('dashboard');
});
