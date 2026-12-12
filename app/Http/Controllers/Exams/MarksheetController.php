<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Models\Result;
use App\Services\Exams\MarksheetService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** On-demand marksheet PDF download (published, non-withheld results only). */
final class MarksheetController extends Controller
{
    public function __invoke(Result $result, MarksheetService $marksheets): Response
    {
        Gate::authorize('downloadMarksheet', $result);

        return $marksheets->download($result);
    }
}
