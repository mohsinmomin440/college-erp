<?php

declare(strict_types=1);

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Dev\UiKitController;
use Illuminate\Support\Facades\Route;

// Roadmap 9.1: routes split by area. Every signed-in route uses the `portal`
// middleware group (auth, active, password.changed, 2fa — see bootstrap/app.php).
require __DIR__.'/web/auth.php';
require __DIR__.'/web/public.php';

Route::middleware('portal')->group(function (): void {
    Route::redirect('/', '/dashboard');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    require __DIR__.'/web/account.php';
    require __DIR__.'/web/admin.php';
    require __DIR__.'/web/academic.php';
    require __DIR__.'/web/staff.php';
    require __DIR__.'/web/students.php';
    require __DIR__.'/web/timetable.php';
    require __DIR__.'/web/attendance.php';
    require __DIR__.'/web/fees.php';
    require __DIR__.'/web/exams.php';
    require __DIR__.'/web/notices.php';
    require __DIR__.'/web/assignments.php';
    require __DIR__.'/web/system.php';
    require __DIR__.'/web/reports.php';
    require __DIR__.'/web/hod.php';
    require __DIR__.'/web/faculty.php';
    require __DIR__.'/web/accountant.php';
    require __DIR__.'/web/student.php';
    require __DIR__.'/web/parent.php';
});

if (app()->environment(['local', 'testing'])) {
    Route::get('/dev/ui', UiKitController::class)->middleware('portal')->name('dev.ui');
}
