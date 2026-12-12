<?php

declare(strict_types=1);

use App\Http\Controllers\Assignments\AssignmentFileController;
use App\Livewire\Assignments\AssignmentIndex;
use App\Livewire\Assignments\AssignmentShow;
use App\Livewire\Assignments\MaterialIndex;
use App\Livewire\Assignments\MyAssignments;
use App\Livewire\Assignments\MyMaterials;
use Illuminate\Support\Facades\Route;

// Phase 6B — Assignments, submissions, and study material library.
Route::get('/assignments/me', MyAssignments::class)
    ->middleware('permission:assignments.submit|assignments.view')
    ->name('assignments.me');

Route::get('/assignments', AssignmentIndex::class)
    ->middleware('role_or_permission:super-admin|admin|hod|assignments.manage')
    ->name('assignments.index');

Route::get('/assignments/{assignment}', AssignmentShow::class)
    ->whereNumber('assignment')
    ->middleware('role_or_permission:super-admin|admin|hod|assignments.manage')
    ->name('assignments.show');

Route::get('/assignments/{assignment}/attachment', [AssignmentFileController::class, 'assignmentAttachment'])
    ->whereNumber('assignment')
    ->name('assignments.attachment');

Route::get('/assignments/submissions/{submission}/download', [AssignmentFileController::class, 'submission'])
    ->whereNumber('submission')
    ->name('assignments.submission.download');

Route::get('/materials/me', MyMaterials::class)
    ->middleware('permission:assignments.submit')
    ->name('materials.me');

Route::get('/materials', MaterialIndex::class)
    ->middleware('role_or_permission:super-admin|admin|hod|assignments.manage')
    ->name('materials.index');

Route::get('/materials/{material}/download', [AssignmentFileController::class, 'studyMaterial'])
    ->whereNumber('material')
    ->name('materials.download');
