<?php

declare(strict_types=1);

use App\Http\Controllers\Students\LeaveAttachmentController;
use App\Http\Controllers\Students\MyAttendanceController;
use App\Livewire\Account\Notifications;
use App\Livewire\Attendance\AttendanceReports;
use App\Livewire\Attendance\MarkSession;
use App\Livewire\Attendance\ScanQr;
use App\Livewire\Attendance\SessionIndex;
use App\Livewire\Attendance\StudentAttendance;
use App\Livewire\Attendance\Substitutions;
use App\Livewire\Attendance\TodayLectures;
use App\Livewire\Leave\LeaveApprovals;
use App\Livewire\Leave\MyLeave;
use Illuminate\Support\Facades\Route;

// Attendance (Module 7). Per-record access is checked again in each component (policies, visibleTo).
Route::prefix('attendance')->name('attendance.')->group(function (): void {
    Route::livewire('/', TodayLectures::class)->middleware('permission:attendance.mark')->name('index');
    Route::livewire('/sessions', SessionIndex::class)->name('sessions');
    Route::livewire('/sessions/{session}', MarkSession::class)->whereNumber('session')->name('session');
    Route::livewire('/scan', ScanQr::class)->middleware('role:student')->name('scan');
    Route::get('/me', MyAttendanceController::class)->middleware('role:student')->name('me');
    Route::livewire('/students/{student}', StudentAttendance::class)->whereNumber('student')->name('student');
    Route::livewire('/substitutions', Substitutions::class)->middleware('permission:attendance.override')->name('substitutions');
    Route::livewire('/reports', AttendanceReports::class)->name('reports');
});

// Student leave (Module 8).
Route::prefix('leave')->name('leave.')->group(function (): void {
    Route::livewire('/', MyLeave::class)->middleware('permission:leave.apply')->name('index');
    Route::livewire('/approvals', LeaveApprovals::class)->middleware('permission:leave.approve')->name('approvals');
    Route::get('/{leave}/attachment', LeaveAttachmentController::class)->whereNumber('leave')->name('attachment');
});

Route::livewire('/notifications', Notifications::class)->name('notifications');
