<?php

declare(strict_types=1);

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Core\PdfService;
use App\Services\Core\UploadService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Student ID card PDF (Module 5): for whoever may view the student. */
final class IdCardController extends Controller
{
    /** CR80 card size in points (85.6 × 54 mm). */
    private const CARD = [0.0, 0.0, 242.65, 153.07];

    public function __invoke(Student $student, PdfService $pdf, UploadService $uploads): Response
    {
        Gate::authorize('view', $student);
        abort_unless($student->status->isEnrolled(), 404, 'ID cards are issued to enrolled students only.');

        $student->load(['user:id,name', 'course:id,code,name', 'currentSemester:id,number', 'division:id,name', 'photo',
            'guardians' => fn ($q) => $q->wherePivot('is_primary', true)]);
        $year = $student->division?->academicYear()->first();

        return $pdf->inline('pdf.id-card', [
            'student' => $student,
            'college' => (string) setting('college.name', config('app.name')),
            'photo' => $student->photo ? $uploads->dataUri($student->photo) : null,
            'qr' => $pdf->qrDataUri($student->enrollment_no, 90),
            'validTill' => $year?->end_date,
            'guardianPhone' => $student->guardians->first()?->phone,
        ], 'id-card-'.$student->enrollment_no.'.pdf', self::CARD, 'landscape');
    }
}
