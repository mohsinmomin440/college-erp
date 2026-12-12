<?php

declare(strict_types=1);

use App\Livewire\System\AuditLogIndex;
use App\Livewire\System\SettingsPage;
use Illuminate\Support\Facades\Route;

// Phase 6C — System settings & audit log viewer.
Route::get('/settings', SettingsPage::class)
    ->middleware('permission:settings.manage')
    ->name('settings.index');

Route::get('/audit', AuditLogIndex::class)
    ->middleware('permission:audit.view')
    ->name('audit.index');
