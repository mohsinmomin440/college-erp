<?php

declare(strict_types=1);

namespace App\Http\Controllers\Timetable;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ActiveRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "My timetable": a faculty member's own week, or a student's division + batches. */
final class MyTimetableController extends Controller
{
    public function __invoke(Request $request, ActiveRole $roles): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($roles->name($user) === 'student' && ($studentId = $user->student()->value('id')) !== null) {
            return redirect()->route('timetable.view', ['mode' => 'student', 'id' => $studentId]);
        }

        if (($facultyId = $user->faculty()->value('id')) !== null) {
            return redirect()->route('timetable.view', ['mode' => 'faculty', 'id' => $facultyId]);
        }

        abort(404);
    }
}
