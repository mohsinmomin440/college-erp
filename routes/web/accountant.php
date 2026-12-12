<?php

declare(strict_types=1);

use App\Livewire\Dashboards\AccountantDashboard;
use Illuminate\Support\Facades\Route;

Route::prefix('accountant')->name('accountant.')->middleware('role:accountant')->group(function (): void {
    Route::get('/dashboard', AccountantDashboard::class)->name('dashboard');
});
