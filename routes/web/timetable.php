<?php

declare(strict_types=1);

use App\Http\Controllers\Timetable\MyTimetableController;
use App\Livewire\Timetable\TimetableBuilder;
use App\Livewire\Timetable\TimetableView;
use Illuminate\Support\Facades\Route;

// Timetable (Module 6). Builder: timetable.manage (HOD limited to own department in the policy).
Route::prefix('timetable')->name('timetable.')->middleware('permission:timetable.view|timetable.manage')->group(function (): void {
    Route::livewire('/', TimetableBuilder::class)->middleware('permission:timetable.manage')->name('index');
    Route::get('/me', MyTimetableController::class)->name('me');
    Route::livewire('/{mode}/{id}', TimetableView::class)->whereIn('mode', TimetableView::MODES)->whereNumber('id')->name('view');
});
