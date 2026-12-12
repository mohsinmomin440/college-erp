<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Models\HallTicket;
use App\Services\Exams\HallTicketService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Hall ticket PDF download: issued tickets only, authorized by HallTicketPolicy. */
final class HallTicketController extends Controller
{
    public function __invoke(HallTicket $ticket, HallTicketService $tickets): Response
    {
        Gate::authorize('download', $ticket);

        return $tickets->download($ticket);
    }
}
