<?php

declare(strict_types=1);

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "My Attendance" for a signed-in student. */
final class MyAttendanceController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $studentId = $user->student()->value('id');
        abort_if($studentId === null, 404);

        return redirect()->route('attendance.student', ['student' => $studentId]);
    }
}
