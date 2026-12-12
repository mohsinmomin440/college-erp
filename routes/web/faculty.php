<?php

declare(strict_types=1);

use App\Livewire\Dashboards\FacultyDashboard;
use Illuminate\Support\Facades\Route;

Route::prefix('faculty')->name('faculty.')->middleware('role:faculty')->group(function (): void {
    Route::get('/dashboard', FacultyDashboard::class)->name('dashboard');
});
