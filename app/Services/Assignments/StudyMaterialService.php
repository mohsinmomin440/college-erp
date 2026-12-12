<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Contracts\FileScanner;
use App\Exceptions\Domain\AssignmentException;
use App\Models\AcademicYear;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Policies\StudyMaterialPolicy;
use App\Services\Core\UploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Study material upload & delete rules (Phase 6B §4.2).
 */
final class StudyMaterialService
{
    public const MAX_FILE_BYTES = 20 * 1024 * 1024;

    /** @var array<string, list<string>> */
    public const ALLOWED_MIMES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'ppt' => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'zip' => ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'],
    ];

    public function __construct(
        private readonly UploadService $uploads,
        private readonly FileScanner $scanner,
        private readonly StudyMaterialPolicy $policy,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AssignmentException
     */
    public function upload(array $data, UploadedFile $file, User $actor): StudyMaterial
    {
        $year = AcademicYear::current();

        if ($year === null) {
            throw new AssignmentException('No current academic year is active.');
        }

        $subject = Subject::query()->findOrFail((int) ($data['subject_id'] ?? 0));
        $facultyId = $actor->faculty()->value('id');

        if (! $actor->can('assignments.manage') || $facultyId === null || ! SubjectAllocation::query()
            ->where('academic_year_id', $year->id)
            ->where('subject_id', $subject->id)
            ->where('faculty_id', $facultyId)
            ->exists()) {
            throw new AssignmentException('You can only upload study material for subjects allocated to you in the current academic year.');
        }

        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '' || mb_strlen($title) > 200) {
            throw new AssignmentException('Title must be between 1 and 200 characters.');
        }

        $description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : null;

        if ($description !== null && mb_strlen($description) > 2000) {
            throw new AssignmentException('Description cannot exceed 2,000 characters.');
        }

        $this->validateFile($file);

        $stored = null;

        try {
            return DB::transaction(function () use ($subject, $year, $title, $description, $file, $actor, &$stored): StudyMaterial {
                $stored = $this->uploads->store($file, 'materials/'.$year->id.'/'.$subject->id, null, $actor->getKey());

                $material = StudyMaterial::query()->create([
                    'subject_id' => $subject->id,
                    'academic_year_id' => $year->id,
                    'title' => $title,
                    'description' => $description,
                    'upload_id' => $stored->id,
                    'uploaded_by' => $actor->getKey(),
                ]);

                $stored->forceFill([
                    'uploadable_type' => $material->getMorphClass(),
                    'uploadable_id' => $material->id,
                ])->save();

                return $material->refresh();
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->deleteFiles($stored);
            }

            throw $e;
        }
    }

    /**
     * @throws AssignmentException
     */
    public function delete(StudyMaterial $material, User $actor): void
    {
        if (! $this->policy->delete($actor, $material)) {
            throw new AssignmentException('You are not allowed to delete this study material.');
        }

        DB::transaction(fn () => $material->delete());
    }

    private function validateFile(UploadedFile $file): void
    {
        if ((int) $file->getSize() > self::MAX_FILE_BYTES) {
            throw new AssignmentException('Study material file size must not exceed 20 MB.');
        }

        $ext = strtolower($file->getClientOriginalExtension());
        $mime = strtolower((string) $file->getMimeType());
        $allowedMimes = self::ALLOWED_MIMES[$ext] ?? null;

        if ($allowedMimes === null || ! in_array($mime, $allowedMimes, true)) {
            throw new AssignmentException('Study material must be a valid pdf, doc, docx, ppt, pptx, or zip file.');
        }

        if (! $this->scanner->scan($file)) {
            throw new AssignmentException('The uploaded file failed the security scan.');
        }
    }
}
