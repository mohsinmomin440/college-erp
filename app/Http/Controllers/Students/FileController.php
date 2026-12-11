<?php

declare(strict_types=1);

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\Student;
use App\Services\Core\UploadService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Private files, streamed only after the Policy check (roadmap 9.5). */
final class FileController extends Controller
{
    public function __construct(private readonly UploadService $uploads) {}

    public function admissionDocument(Admission $admission, AdmissionDocument $document): StreamedResponse
    {
        Gate::authorize('view', $admission);
        abort_unless($document->admission_id === $admission->id, 404);

        return $this->uploads->response($document->upload);
    }

    public function studentPhoto(Student $student): StreamedResponse
    {
        Gate::authorize('view', $student);
        abort_if($student->photo === null, 404);

        return $this->uploads->response($student->photo);
    }
}
