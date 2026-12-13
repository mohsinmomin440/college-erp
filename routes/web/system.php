<?php

declare(strict_types=1);

use App\Livewire\System\AuditLogIndex;
use App\Livewire\System\HealthPage;
use App\Livewire\System\SettingsPage;
use Illuminate\Support\Facades\Route;

// Phase 6C & 7B — System settings, health & audit log viewer.
Route::get('/settings', SettingsPage::class)
    ->middleware('permission:settings.manage')
    ->name('settings.index');

Route::get('/system/health', HealthPage::class)
    ->middleware('permission:settings.manage')
    ->name('system.health');

Route::get('/audit', AuditLogIndex::class)
    ->middleware('permission:audit.view')
    ->name('audit.index');
