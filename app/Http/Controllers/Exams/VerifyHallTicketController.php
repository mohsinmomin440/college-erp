<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Models\HallTicket;
use App\Support\VerificationToken;
use Illuminate\Contracts\View\View;

/** Public QR target for a hall ticket. Invalid or unissued tokens return 404. */
final class VerifyHallTicketController extends Controller
{
    public function __invoke(string $token): View
    {
        $ulid = VerificationToken::verify(VerificationToken::PURPOSE_HALL_TICKET, $token);
        abort_if($ulid === null, 404);

        $ticket = HallTicket::query()
            ->with(['student.user:id,name', 'student.course:id,code,name', 'exam.academicYear:id,name', 'exam.semester:id,name'])
            ->where('verification_id', $ulid)
            ->whereNotNull('issued_at')
            ->first();

        abort_if($ticket === null, 404);

        return view('exams.verify-hall-ticket', [
            'ticket' => $ticket,
            'college' => (string) setting('college.name', config('app.name')),
        ]);
    }
}
