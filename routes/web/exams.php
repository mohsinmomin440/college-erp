<?php

declare(strict_types=1);

use App\Http\Controllers\Exams\CertificateController;
use App\Http\Controllers\Exams\HallTicketController;
use App\Http\Controllers\Exams\MarksheetController;
use App\Livewire\Exams\CertificateIndex;
use App\Livewire\Exams\ExamIndex;
use App\Livewire\Exams\ExamShow;
use App\Livewire\Exams\MarkSheetEditor;
use App\Livewire\Exams\MarksImportPage;
use App\Livewire\Exams\MarksIndex;
use App\Livewire\Exams\MyResults;
use App\Livewire\Exams\ResultReports;
use App\Livewire\Exams\RevaluationQueue;
use App\Livewire\Exams\VerifyQueue;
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

Route::prefix('marks')->name('marks.')->group(function (): void {
    Route::livewire('/', MarksIndex::class)->middleware('permission:marks.enter')->name('index');
    Route::livewire('/verify', VerifyQueue::class)->middleware('permission:marks.verify')->name('verify');
    Route::livewire('/sheets/{sheet}', MarkSheetEditor::class)
        ->whereNumber('sheet')
        ->middleware('permission:marks.enter|marks.verify|exams.manage')
        ->name('sheet');
    Route::livewire('/sheets/{sheet}/import', MarksImportPage::class)
        ->whereNumber('sheet')
        ->middleware('permission:marks.enter')
        ->name('import');
});

Route::prefix('results')->name('results.')->group(function (): void {
    Route::livewire('/me', MyResults::class)->middleware('permission:results.view')->name('me');
    Route::livewire('/reports', ResultReports::class)->middleware('permission:exams.manage')->name('reports');
    Route::get('/{result}/marksheet', MarksheetController::class)
        ->whereNumber('result')
        ->middleware('permission:results.view')
        ->name('marksheet');
});

Route::livewire('/revaluations', RevaluationQueue::class)
    ->middleware('permission:exams.manage|marks.verify')
    ->name('revaluations.index');

Route::prefix('certificates')->name('certificates.')->middleware('permission:certificates.approve|certificates.request')->group(function (): void {
    Route::livewire('/', CertificateIndex::class)->name('index');
    Route::get('/{certificate}/download', CertificateController::class)->whereNumber('certificate')->name('download');
});
