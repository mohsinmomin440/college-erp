<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Contracts\FileScanner;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AssignmentException;
use App\Models\Assignment;
use App\Models\Student;
use App\Models\SubjectAllocation;
use App\Models\Upload;
use App\Models\User;
use App\Services\Core\UploadService;
use App\Services\Dashboard\DashboardCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Assignment CRUD, canonical roster query, and pending count calculation (Phase 6B §4.2).
 */
final class AssignmentService
{
    public const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;

    /** @var array<string, list<string>> */
    public const ALLOWED_ATTACHMENT_MIMES = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'zip' => ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    public function __construct(
        private readonly UploadService $uploads,
        private readonly FileScanner $scanner,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AssignmentException
     */
    public function create(array $data, User $actor, ?UploadedFile $attachment = null): Assignment
    {
        $allocation = SubjectAllocation::query()->with('faculty')->findOrFail((int) ($data['subject_allocation_id'] ?? 0));

        if (! $actor->can('assignments.manage') || $allocation->faculty->user_id !== $actor->getKey()) {
            throw new AssignmentException('Only the faculty allocated to this subject/division can create an assignment.');
        }

        $title = $this->validateTitle((string) ($data['title'] ?? ''));
        $description = $this->validateDescription($data['description'] ?? null);
        $maxMarks = $this->validateMaxMarks($data['max_marks'] ?? null);
        $dueAt = Carbon::parse((string) ($data['due_at'] ?? ''));

        if ($dueAt->lte(now())) {
            throw new AssignmentException('Due date and time must be in the future.');
        }

        if ($attachment !== null) {
            $this->validateAttachment($attachment);
        }

        $stored = null;

        try {
            return DB::transaction(function () use ($allocation, $title, $description, $dueAt, $maxMarks, $data, $actor, $attachment, &$stored): Assignment {
                $assignment = Assignment::query()->create([
                    'subject_allocation_id' => $allocation->id,
                    'title' => $title,
                    'description' => $description,
                    'due_at' => $dueAt,
                    'max_marks' => $maxMarks,
                    'allow_late' => (bool) ($data['allow_late'] ?? false),
                    'created_by' => $actor->getKey(),
                ]);

                if ($attachment !== null) {
                    $stored = $this->uploads->store($attachment, 'assignments/'.$assignment->id.'/brief', $assignment, $actor->getKey());
                    $assignment->forceFill(['attachment_upload_id' => $stored->id])->save();
                }

                DashboardCache::invalidate('admin', 'hod');

                return $assignment->refresh();
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->deleteFiles($stored);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AssignmentException
     */
    public function update(Assignment $assignment, array $data, User $actor, ?UploadedFile $attachment = null, bool $removeAttachment = false): Assignment
    {
        $assignment->loadMissing('allocation.faculty');

        if (! $actor->can('assignments.manage') || $assignment->allocation->faculty->user_id !== $actor->getKey()) {
            throw new AssignmentException('Only the allocation faculty can edit this assignment.');
        }

        $title = $this->validateTitle((string) ($data['title'] ?? ''));
        $description = $this->validateDescription($data['description'] ?? null);
        $maxMarks = $this->validateMaxMarks($data['max_marks'] ?? null);
        $dueAt = Carbon::parse((string) ($data['due_at'] ?? ''));

        if ($assignment->submissions()->exists() && $dueAt->lt($assignment->due_at)) {
            throw new AssignmentException('Once submissions exist, the due date can only be extended, not moved earlier.');
        }

        if ($attachment !== null) {
            $this->validateAttachment($attachment);
        }

        $stored = null;
        $oldUpload = null;

        try {
            $updated = DB::transaction(function () use ($assignment, $title, $description, $dueAt, $maxMarks, $data, $actor, $attachment, $removeAttachment, &$stored, &$oldUpload): Assignment {
                /** @var Assignment $locked */
                $locked = Assignment::query()->with('attachment')->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();
                $newUploadId = $locked->attachment_upload_id;

                if ($attachment !== null) {
                    $stored = $this->uploads->store($attachment, 'assignments/'.$locked->id.'/brief', $locked, $actor->getKey());
                    $oldUpload = $locked->attachment;
                    $newUploadId = $stored->id;
                } elseif ($removeAttachment && $locked->attachment_upload_id !== null) {
                    $oldUpload = $locked->attachment;
                    $newUploadId = null;
                }

                $locked->forceFill([
                    'title' => $title,
                    'description' => $description,
                    'due_at' => $dueAt,
                    'max_marks' => $maxMarks,
                    'allow_late' => (bool) ($data['allow_late'] ?? false),
                    'attachment_upload_id' => $newUploadId,
                ])->save();

                return $locked;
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

        return $updated->refresh();
    }

    /**
     * @throws AssignmentException
     */
    public function delete(Assignment $assignment, User $actor): void
    {
        $assignment->loadMissing('allocation.faculty');

        if (! $actor->can('assignments.manage') || $assignment->allocation->faculty->user_id !== $actor->getKey()) {
            throw new AssignmentException('Only the allocation faculty can delete this assignment.');
        }

        DB::transaction(function () use ($assignment): void {
            /** @var Assignment $locked */
            $locked = Assignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->submissions()->exists()) {
                throw new AssignmentException('Cannot delete an assignment that already has student submissions.');
            }

            $locked->delete();
            DashboardCache::invalidate('admin', 'hod');
        });
    }

    /**
     * Canonical roster query (Phase 6B §4.2):
     * students with an enrollment in the allocation's (academic year, semester, division),
     * enrollment status `active` or `detained`, student status not `dropped`/`tc_issued`,
     * and matching `batch_id` via `student_batches` when the allocation specifies a batch.
     *
     * @return Builder<Student>
     */
    public function rosterQuery(SubjectAllocation $allocation): Builder
    {
        $allocation->loadMissing('division:id,semester_id');

        return Student::query()
            ->whereNotIn('students.status', [StudentStatus::Dropped->value, StudentStatus::TcIssued->value])
            ->whereHas('enrollments', fn (Builder $e) => $e
                ->where('academic_year_id', $allocation->academic_year_id)
                ->where('semester_id', $allocation->division->semester_id)
                ->where('division_id', $allocation->division_id)
                ->whereIn('status', [EnrollmentStatus::Active->value, EnrollmentStatus::Detained->value]))
            ->when($allocation->batch_id !== null, fn (Builder $q) => $q->whereHas('batches', fn (Builder $b) => $b->whereKey($allocation->batch_id)));
    }

    /** @return Collection<int, Student> */
    public function roster(Assignment $assignment): Collection
    {
        $assignment->loadMissing('allocation.division:id,semester_id');

        return $this->rosterQuery($assignment->allocation)
            ->with('user:id,name')
            ->orderBy('enrollment_no')
            ->get();
    }

    public function isOnRoster(Assignment $assignment, Student $student): bool
    {
        $assignment->loadMissing('allocation.division:id,semester_id');

        return $this->rosterQuery($assignment->allocation)
            ->whereKey($student->getKey())
            ->exists();
    }

    /**
     * Overdue assignments on $student's roster with no submission (§4.2).
     */
    public function pendingCountForStudent(Student $student): int
    {
        return $this->pendingCountsForStudents([$student->id])[$student->id] ?? 0;
    }

    /**
     * Aggregate overdue unsubmitted assignment count per student (one query for Risk & dashboards).
     *
     * @param  list<int>  $studentIds
     * @param  int|null  $academicYearId  restrict to one academic year (null = all years)
     * @return array<int, int> student_id => pending count
     */
    public function pendingCountsForStudents(array $studentIds, ?int $academicYearId = null): array
    {
        if ($studentIds === []) {
            return [];
        }

        $rows = DB::table('assignments as a')
            ->join('subject_allocations as sa', 'sa.id', '=', 'a.subject_allocation_id')
            ->join('divisions as d', 'd.id', '=', 'sa.division_id')
            ->join('student_enrollments as se', function ($join): void {
                $join->on('se.academic_year_id', '=', 'sa.academic_year_id')
                    ->on('se.semester_id', '=', 'd.semester_id')
                    ->on('se.division_id', '=', 'sa.division_id');
            })
            ->join('students as st', 'st.id', '=', 'se.student_id')
            ->leftJoin('assignment_submissions as sub', function ($join): void {
                $join->on('sub.assignment_id', '=', 'a.id')
                    ->on('sub.student_id', '=', 'st.id');
            })
            ->whereNull('a.deleted_at')
            ->whereNull('st.deleted_at')
            ->where('a.due_at', '<', now())
            ->whereIn('st.id', $studentIds)
            ->whereNotIn('st.status', [StudentStatus::Dropped->value, StudentStatus::TcIssued->value])
            ->whereIn('se.status', [EnrollmentStatus::Active->value, EnrollmentStatus::Detained->value])
            ->whereNull('sub.id')
            ->when($academicYearId !== null, fn ($q) => $q->where('sa.academic_year_id', $academicYearId))
            ->where(function ($batch): void {
                $batch->whereNull('sa.batch_id')
                    ->orWhereExists(function ($sb): void {
                        $sb->selectRaw('1')
                            ->from('student_batches as sb')
                            ->whereColumn('sb.batch_id', 'sa.batch_id')
                            ->whereColumn('sb.student_id', 'st.id');
                    });
            })
            ->groupBy('st.id')
            ->selectRaw('st.id as student_id, COUNT(DISTINCT a.id) as pending_count')
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->student_id] = (int) $row->pending_count;
        }

        return $counts;
    }

    private function validateTitle(string $title): string
    {
        $trimmed = trim($title);

        if ($trimmed === '' || mb_strlen($trimmed) > 200) {
            throw new AssignmentException('Assignment title must be between 1 and 200 characters.');
        }

        return $trimmed;
    }

    private function validateDescription(mixed $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $trimmed = trim((string) $description);

        if ($trimmed === '') {
            return null;
        }

        if (mb_strlen($trimmed) > 10000) {
            throw new AssignmentException('Assignment description cannot exceed 10,000 characters.');
        }

        return $trimmed;
    }

    private function validateMaxMarks(mixed $raw): int
    {
        if (! is_numeric($raw)) {
            throw new AssignmentException('Maximum marks must be a positive whole number.');
        }

        $marks = (int) $raw;

        if ($marks < 1 || $marks > 1000) {
            throw new AssignmentException('Maximum marks must be between 1 and 1000.');
        }

        return $marks;
    }

    private function validateAttachment(UploadedFile $file): void
    {
        if ((int) $file->getSize() > self::MAX_ATTACHMENT_BYTES) {
            throw new AssignmentException('Attachment size must not exceed 10 MB.');
        }

        $ext = strtolower($file->getClientOriginalExtension());
        $mime = strtolower((string) $file->getMimeType());
        $allowedMimes = self::ALLOWED_ATTACHMENT_MIMES[$ext] ?? null;

        if ($allowedMimes === null || ! in_array($mime, $allowedMimes, true)) {
            throw new AssignmentException('Attachment must be a valid pdf, doc, docx, zip, jpg, or png file.');
        }

        if (! $this->scanner->scan($file)) {
            throw new AssignmentException('The uploaded attachment failed the security scan.');
        }
    }
}
