<?php

declare(strict_types=1);

use App\Http\Controllers\Students\FileController;
use App\Http\Controllers\Students\IdCardController;
use App\Http\Controllers\Students\MyProfileController;
use App\Http\Controllers\Students\StudentPrivacyExportController;
use App\Livewire\Admissions\AdmissionIndex;
use App\Livewire\Admissions\AdmissionReview;
use App\Livewire\Students\StudentCreate;
use App\Livewire\Students\StudentEdit;
use App\Livewire\Students\StudentImport;
use App\Livewire\Students\StudentIndex;
use App\Livewire\Students\StudentPromote;
use App\Livewire\Students\StudentShow;
use Illuminate\Support\Facades\Route;

// Admissions (Admin) and students (scoped by Student::visibleTo + StudentPolicy).
Route::prefix('admissions')->name('admissions.')->middleware('permission:admissions.approve')->group(function (): void {
    Route::livewire('/', AdmissionIndex::class)->name('index');
    Route::livewire('/{admission}', AdmissionReview::class)->whereNumber('admission')->name('show');
    Route::get('/{admission}/documents/{document}', [FileController::class, 'admissionDocument'])
        ->whereNumber(['admission', 'document'])->name('documents.show');
});

Route::prefix('students')->name('students.')->group(function (): void {
    Route::livewire('/', StudentIndex::class)->name('index');
    Route::get('/me', MyProfileController::class)->middleware('role:student')->name('me');
    Route::livewire('/create', StudentCreate::class)->middleware('permission:students.manage')->name('create');
    Route::livewire('/{student}', StudentShow::class)->whereNumber('student')->name('show');
    Route::livewire('/{student}/edit', StudentEdit::class)->whereNumber('student')->middleware('permission:students.manage')->name('edit');
    Route::get('/{student}/photo', [FileController::class, 'studentPhoto'])->whereNumber('student')->name('photo');
});

Route::prefix('students')->name('students.')->group(function (): void {
    Route::get('/{student}/id-card', IdCardController::class)->whereNumber('student')->name('id-card');
    Route::middleware('permission:students.manage')->group(function (): void {
        Route::livewire('/import', StudentImport::class)->name('import');
        Route::livewire('/promote', StudentPromote::class)->name('promote');
        Route::get('/{student}/export', StudentPrivacyExportController::class)->whereNumber('student')->name('export');
    });
});
