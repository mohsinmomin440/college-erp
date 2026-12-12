<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Models\User;
use App\Services\Core\UploadService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private download endpoint for user-generated background report exports (Phase 6D §6.2).
 */
final class ReportExportController extends Controller
{
    public function download(Upload $upload, UploadService $uploads): StreamedResponse
    {
        Gate::authorize('reports.export');

        /** @var User $actor */
        $actor = auth()->user();

        abort_unless(
            str_starts_with($upload->path, 'exports/') && $upload->uploaded_by === $actor->getKey(),
            403,
        );

        return $uploads->response($upload);
    }
}
