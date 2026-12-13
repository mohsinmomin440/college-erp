<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\FacultyAttendanceController;
use App\Http\Controllers\Api\V1\NoticeController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\ResultController;
use App\Http\Controllers\Api\V1\StudentAttendanceController;
use App\Http\Controllers\Api\V1\StudentFeeController;
use App\Http\Controllers\Api\V1\TimetableController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');

    Route::middleware(['auth:sanctum', 'active', 'password.changed'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');

        // Student & parent endpoints (ownership enforced via AuthorizesApiStudent + existing Policies).
        Route::get('/students/{student}/attendance', StudentAttendanceController::class)
            ->whereNumber('student')
            ->name('students.attendance');
        Route::get('/students/{student}/fees', StudentFeeController::class)
            ->whereNumber('student')
            ->name('students.fees');
        Route::get('/students/{student}/receipts', [ReceiptController::class, 'index'])
            ->whereNumber('student')
            ->name('students.receipts');
        Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])
            ->whereNumber('receipt')
            ->name('receipts.show');
        Route::get('/students/{student}/results', [ResultController::class, 'index'])
            ->whereNumber('student')
            ->name('students.results');
        Route::get('/results/{result}', [ResultController::class, 'show'])
            ->whereNumber('result')
            ->name('results.show');
        Route::get('/students/{student}/timetable', TimetableController::class)
            ->whereNumber('student')
            ->name('students.timetable');

        // Notices (Student, Parent, Faculty).
        Route::middleware('ability:student:read,parent:read,faculty:read')->group(function (): void {
            Route::get('/notices', [NoticeController::class, 'index'])->name('notices.index');
            Route::get('/notices/{notice}', [NoticeController::class, 'show'])
                ->whereNumber('notice')
                ->name('notices.show');
        });

        // Faculty attendance endpoints.
        Route::middleware('abilities:faculty:attendance')->group(function (): void {
            Route::get('/faculty/lectures/today', [FacultyAttendanceController::class, 'todayLectures'])
                ->name('faculty.lectures.today');
            Route::post('/faculty/lectures/open', [FacultyAttendanceController::class, 'openLecture'])
                ->name('faculty.lectures.open');
            Route::get('/attendance-sessions/{session}', [FacultyAttendanceController::class, 'showSession'])
                ->whereNumber('session')
                ->name('attendance-sessions.show');
            Route::put('/attendance-sessions/{session}/records', [FacultyAttendanceController::class, 'saveRecords'])
                ->whereNumber('session')
                ->name('attendance-sessions.records');
            Route::post('/attendance-sessions/{session}/submit', [FacultyAttendanceController::class, 'submitSession'])
                ->whereNumber('session')
                ->name('attendance-sessions.submit');
        });
    });
});
