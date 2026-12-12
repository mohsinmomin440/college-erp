<?php

declare(strict_types=1);

use App\Livewire\Dashboards\HodDashboard;
use Illuminate\Support\Facades\Route;

Route::prefix('hod')->name('hod.')->middleware('role:hod')->group(function (): void {
    Route::get('/dashboard', HodDashboard::class)->name('dashboard');
});
