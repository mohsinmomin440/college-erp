<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Student;
use App\Models\User;
use App\Services\Students\StudentPrivacyExportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generates a large student privacy data archive in the background (Phase 7B).
 */
final class ExportStudentDataJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public readonly int $studentId,
        public readonly int $actorId,
    ) {}

    public function handle(StudentPrivacyExportService $exports): void
    {
        $student = Student::withTrashed()->findOrFail($this->studentId);
        $actor = User::query()->findOrFail($this->actorId);

        $exports->generateQueuedExport($student, $actor);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Student privacy export job failed permanently.', [
            'student_id' => $this->studentId,
            'actor_id' => $this->actorId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
