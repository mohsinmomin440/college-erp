<?php

declare(strict_types=1);

use App\Http\Controllers\Exams\HallTicketController;
use App\Livewire\Exams\ExamIndex;
use App\Livewire\Exams\ExamShow;
use Illuminate\Support\Facades\Route;

// Exams, Marks, Results & Certificates (Modules 10, 11, 14).
Route::prefix('exams')->name('exams.')->group(function (): void {
    Route::middleware('permission:exams.manage')->group(function (): void {
        Route::livewire('/', ExamIndex::class)->name('index');
        Route::livewire('/{exam}', ExamShow::class)->whereNumber('exam')->name('show');
    });

    Route::get('/hall-tickets/{ticket}/download', HallTicketController::class)
        ->whereNumber('ticket')
        ->middleware('permission:exams.manage|exams.view')
        ->name('hall-tickets.download');
});
