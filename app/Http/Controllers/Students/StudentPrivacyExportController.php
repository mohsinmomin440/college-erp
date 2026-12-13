<?php

declare(strict_types=1);

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use App\Services\Students\StudentPrivacyExportService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Generates or queues a student's privacy ZIP export (Admin / Super Admin only, Phase 7B).
 */
final class StudentPrivacyExportController extends Controller
{
    public function __invoke(Student $student, StudentPrivacyExportService $exports): Response|RedirectResponse
    {
        Gate::authorize('exportData', $student);

        /** @var User $actor */
        $actor = auth()->user();

        if ($exports->shouldQueue($student)) {
            $exports->queueExport($student, $actor);
            Toast::info('Student data export queued — you will receive a notification when the ZIP is ready.');

            return redirect()->route('students.show', $student);
        }

        $archive = $exports->exportSync($student, $actor);

        return response($archive['bytes'], 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$archive['filename'].'"',
            'Content-Length' => (string) strlen($archive['bytes']),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
