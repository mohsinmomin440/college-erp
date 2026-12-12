<?php

declare(strict_types=1);

use App\Http\Controllers\Reports\ReportExportController;
use App\Livewire\Reports\AtRiskStudents;
use App\Livewire\Reports\ReportHub;
use App\Livewire\Reports\ReportShow;
use Illuminate\Support\Facades\Route;

// Phase 6D — Unified Reports Hub, dynamic exporters, and At-Risk analytics.
Route::get('/reports', ReportHub::class)
    ->middleware('permission:reports.view')
    ->name('reports.index');

Route::get('/reports/at-risk', AtRiskStudents::class)
    ->middleware('permission:reports.view')
    ->name('reports.at-risk');

Route::get('/reports/exports/{upload}', [ReportExportController::class, 'download'])
    ->whereNumber('upload')
    ->middleware('permission:reports.export')
    ->name('reports.exports.download');

Route::get('/reports/{key}', ReportShow::class)
    ->where('key', '[a-z0-9.-]+')
    ->middleware('permission:reports.view')
    ->name('reports.show');
