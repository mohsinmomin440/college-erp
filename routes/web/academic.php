<?php

declare(strict_types=1);

use App\Livewire\Academic\AcademicSetupHub;
use App\Livewire\Academic\AcademicYearIndex;
use App\Livewire\Academic\BatchIndex;
use App\Livewire\Academic\CloneYear;
use App\Livewire\Academic\CourseIndex;
use App\Livewire\Academic\DepartmentIndex;
use App\Livewire\Academic\DivisionBatches;
use App\Livewire\Academic\DivisionIndex;
use App\Livewire\Academic\GradeScaleIndex;
use App\Livewire\Academic\HolidayIndex;
use App\Livewire\Academic\PeriodIndex;
use App\Livewire\Academic\RoomIndex;
use App\Livewire\Academic\SemesterIndex;
use App\Livewire\Academic\SubjectAllocationIndex;
use App\Livewire\Academic\SubjectIndex;
use Illuminate\Support\Facades\Route;

// Academic Setup (Module 3). Admin manages (academic.manage); HOD/Faculty view
// (academic.view). Writes are re-authorized in AcademicPolicy.
Route::prefix('academic')->name('academic.')->middleware('permission:academic.view|academic.manage')->group(function (): void {
    Route::livewire('/', AcademicSetupHub::class)->name('index');
    Route::livewire('/years', AcademicYearIndex::class)->name('years');
    Route::livewire('/departments', DepartmentIndex::class)->name('departments');
    Route::livewire('/courses', CourseIndex::class)->name('courses');
    Route::livewire('/semesters', SemesterIndex::class)->name('semesters');
    Route::livewire('/subjects', SubjectIndex::class)->name('subjects');
    Route::livewire('/divisions', DivisionIndex::class)->name('divisions');
    Route::livewire('/divisions/{division}/batches', DivisionBatches::class)->name('divisions.batches');
    Route::livewire('/batches', BatchIndex::class)->name('batches');
    Route::livewire('/allocations', SubjectAllocationIndex::class)->name('allocations');
    Route::livewire('/periods', PeriodIndex::class)->name('periods');
    Route::livewire('/rooms', RoomIndex::class)->name('rooms');
    Route::livewire('/grade-scale', GradeScaleIndex::class)->name('grade-scale');
    Route::livewire('/holidays', HolidayIndex::class)->name('holidays');
    Route::livewire('/clone-year', CloneYear::class)->middleware('permission:academic.manage')->name('clone-year');
});
