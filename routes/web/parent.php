<?php

declare(strict_types=1);

use App\Livewire\Dashboards\ParentDashboard;
use Illuminate\Support\Facades\Route;

Route::prefix('parent')->name('parent.')->middleware('role:parent')->group(function (): void {
    Route::get('/dashboard', ParentDashboard::class)->name('dashboard');
});
