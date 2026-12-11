<?php

declare(strict_types=1);

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Attendance\LeaveService;
use App\Services\Core\UploadService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A leave's certificate: for the student who applied and the people who may decide it. */
final class LeaveAttachmentController extends Controller
{
    public function __invoke(Request $request, LeaveRequest $leave, LeaveService $leaves, UploadService $uploads): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $leave->loadMissing(['student', 'attachment']);

        abort_unless($leave->student->user_id === $user->id || $leaves->canDecide($user, $leave->student), 403);
        abort_if($leave->attachment === null, 404);

        return $uploads->response($leave->attachment);
    }
}
