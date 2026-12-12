<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Contracts\FileScanner;
use App\Exceptions\Domain\AssignmentException;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Student;
use App\Models\Upload;
use App\Models\User;
use App\Services\Core\UploadService;
use App\Services\Exams\GradeCalculator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Assignment submissions (replace before due, late once if allowed, locked when graded)
 * and grading with integer hundredths validation (Phase 6B §4.2).
 */
final class SubmissionService
{
    public const MAX_FILE_BYTES = 10 * 1024 * 1024;

    /** @var array<string, list<string>> */
    public const ALLOWED_MIMES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'zip' => ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    public function __construct(
        private readonly AssignmentService $assignments,
        private readonly UploadService $uploads,
        private readonly FileScanner $scanner,
    ) {}

    /**
     * @throws AssignmentException
     */
    public function submit(Assignment $assignment, Student $student, UploadedFile $file, User $actor): AssignmentSubmission
    {
        if (! $actor->can('assignments.submit') || $student->user_id !== $actor->getKey()) {
            throw new AssignmentException('You can only submit your own assignment.');
        }

        if (! $this->assignments->isOnRoster($assignment, $student)) {
            throw new AssignmentException('You are not enrolled in this assignment’s roster.');
        }

        $this->validateFile($file);

        $stored = null;
        $oldUpload = null;

        try {
            $submission = DB::transaction(function () use ($assignment, $student, $file, $actor, &$stored, &$oldUpload): AssignmentSubmission {
                /** @var Assignment $lockedAssignment */
                $lockedAssignment = Assignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();

                /** @var AssignmentSubmission|null $existing */
                $existing = AssignmentSubmission::query()
                    ->with('upload')
                    ->where('assignment_id', $lockedAssignment->id)
                    ->where('student_id', $student->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null && $existing->isGraded()) {
                    throw new AssignmentException('This submission has already been graded and cannot be changed.');
                }

                $isLate = now()->gt($lockedAssignment->due_at);

                if ($isLate) {
                    if (! $lockedAssignment->allow_late) {
                        throw new AssignmentException('The due date has passed and late submissions are not allowed.');
                    }

                    if ($existing !== null) {
                        throw new AssignmentException('Resubmission is not allowed after the due date.');
                    }
                }

                $stored = $this->uploads->store(
                    $file,
                    'assignments/'.$lockedAssignment->id.'/'.$student->id,
                    null,
                    $actor->getKey(),
                );

                if ($existing !== null) {
                    $oldUpload = $existing->upload;
                    $existing->forceFill([
                        'upload_id' => $stored->id,
                        'submitted_at' => now(),
                        'is_late' => false,
                    ])->save();

                    $stored->forceFill([
                        'uploadable_type' => $existing->getMorphClass(),
                        'uploadable_id' => $existing->id,
                    ])->save();

                    return $existing;
                }

                $created = AssignmentSubmission::query()->create([
                    'assignment_id' => $lockedAssignment->id,
                    'student_id' => $student->id,
                    'upload_id' => $stored->id,
                    'submitted_at' => now(),
                    'is_late' => $isLate,
                ]);

                $stored->forceFill([
                    'uploadable_type' => $created->getMorphClass(),
                    'uploadable_id' => $created->id,
                ])->save();

                return $created;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->deleteFiles($stored);
            }

            throw $e;
        }

        if ($oldUpload instanceof Upload) {
            $this->uploads->deleteFiles($oldUpload);
            $oldUpload->delete();
        }

        return $submission->refresh();
    }

    /**
     * Grade (or re-grade) a student's submission using integer hundredths (no floats).
     *
     * @throws AssignmentException
     */
    public function grade(
        AssignmentSubmission $submission,
        int|string $marksInput,
        ?string $feedback,
        User $actor,
    ): AssignmentSubmission {
        $submission->loadMissing('assignment.allocation.faculty');
        $assignment = $submission->assignment;

        if (! $actor->can('assignments.manage') || $assignment->allocation->faculty->user_id !== $actor->getKey()) {
            throw new AssignmentException('Only the faculty allocated to this assignment can grade submissions.');
        }

        try {
            $hundredths = GradeCalculator::tryParseHundredths($marksInput);
        } catch (InvalidArgumentException) {
            throw new AssignmentException('Marks must be a valid number with at most 2 decimal places.');
        }

        if ($hundredths === null) {
            throw new AssignmentException('Enter marks for this submission.');
        }

        if ($hundredths < 0) {
            throw new AssignmentException('Marks cannot be negative.');
        }

        if ($hundredths > $assignment->max_marks * 100) {
            throw new AssignmentException('Marks cannot exceed '.$assignment->max_marks.'.');
        }

        $trimmedFeedback = $feedback !== null && trim($feedback) !== '' ? trim($feedback) : null;

        if ($trimmedFeedback !== null && mb_strlen($trimmedFeedback) > 2000) {
            throw new AssignmentException('Feedback cannot exceed 2,000 characters.');
        }

        $formattedMarks = GradeCalculator::formatHundredths($hundredths);

        return DB::transaction(function () use ($submission, $formattedMarks, $trimmedFeedback, $actor): AssignmentSubmission {
            /** @var AssignmentSubmission $locked */
            $locked = AssignmentSubmission::query()->whereKey($submission->getKey())->lockForUpdate()->firstOrFail();

            $oldMarks = $locked->marks;
            $isRegrade = $locked->graded_at !== null;

            $locked->forceFill([
                'marks' => $formattedMarks,
                'feedback' => $trimmedFeedback,
                'graded_by' => $actor->getKey(),
                'graded_at' => now(),
            ])->save();

            activity('audit')
                ->performedOn($locked)
                ->causedBy($actor)
                ->event($isRegrade ? 'regraded' : 'graded')
                ->withProperties([
                    'assignment_id' => $locked->assignment_id,
                    'student_id' => $locked->student_id,
                    'old_marks' => $oldMarks,
                    'new_marks' => $formattedMarks,
                ])
                ->log($isRegrade ? 'Submission re-graded' : 'Submission graded');

            return $locked->refresh();
        });
    }

    private function validateFile(UploadedFile $file): void
    {
        if ((int) $file->getSize() > self::MAX_FILE_BYTES) {
            throw new AssignmentException('Submission file size must not exceed 10 MB.');
        }

        $ext = strtolower($file->getClientOriginalExtension());
        $mime = strtolower((string) $file->getMimeType());
        $allowedMimes = self::ALLOWED_MIMES[$ext] ?? null;

        if ($allowedMimes === null || ! in_array($mime, $allowedMimes, true)) {
            throw new AssignmentException('Submission file must be pdf, doc, docx, zip, jpg, or png.');
        }

        if (! $this->scanner->scan($file)) {
            throw new AssignmentException('The uploaded file failed the security scan.');
        }
    }
}
