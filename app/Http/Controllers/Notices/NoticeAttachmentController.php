<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notices;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Services\Core\UploadService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stream notice attachment privately only to viewers authorized by NoticePolicy. */
final class NoticeAttachmentController extends Controller
{
    public function __invoke(Notice $notice, UploadService $uploads): StreamedResponse
    {
        Gate::authorize('view', $notice);
        $notice->loadMissing('attachment');
        abort_if($notice->attachment === null, 404);

        return $uploads->response($notice->attachment);
    }
}
