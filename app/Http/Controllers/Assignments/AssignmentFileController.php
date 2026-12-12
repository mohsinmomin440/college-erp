<?php

declare(strict_types=1);

namespace App\Http\Controllers\Assignments;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\StudyMaterial;
use App\Services\Core\UploadService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stream assignment briefs, student submissions, and study materials via policy checks. */
final class AssignmentFileController extends Controller
{
    public function assignmentAttachment(Assignment $assignment, UploadService $uploads): StreamedResponse
    {
        Gate::authorize('view', $assignment);
        $assignment->loadMissing('attachment');
        abort_if($assignment->attachment === null, 404);

        return $uploads->response($assignment->attachment);
    }

    public function submission(AssignmentSubmission $submission, UploadService $uploads): StreamedResponse
    {
        Gate::authorize('download', $submission);
        $submission->loadMissing('upload');

        return $uploads->response($submission->upload);
    }

    public function studyMaterial(StudyMaterial $material, UploadService $uploads): StreamedResponse
    {
        Gate::authorize('view', $material);
        $material->loadMissing('upload');

        return $uploads->response($material->upload);
    }
}
