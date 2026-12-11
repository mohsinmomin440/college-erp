<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\EmploymentStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\AcademicSetupException;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\Division;
use App\Models\Faculty;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Services\Timetable\TimetableService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Assign faculty to subject + division (+ batch) (Module 3). The academic year
 * always comes from the division; the subject must belong to the division's
 * course and semester. Unique per (year, subject, division, batch).
 */
final class SubjectAllocationService
{
    public function __construct(private readonly TimetableService $timetable) {}

    private const DUPLICATE = 1062;

    /**
     * @param  array{division_id: int|string, subject_id: int|string, batch_id?: int|string|null, faculty_id: int|string}  $data
     *
     * @throws AcademicSetupException
     */
    public function save(?SubjectAllocation $allocation, array $data): SubjectAllocation
    {
        $division = Division::query()->with('academicYear')->findOrFail((int) $data['division_id']);
        $subject = Subject::query()->findOrFail((int) $data['subject_id']);
        $batchId = ($data['batch_id'] ?? null) ? (int) $data['batch_id'] : null;
        $faculty = Faculty::query()->with('user')->findOrFail((int) $data['faculty_id']);

        $this->assertConsistent($allocation, $division, $subject, $batchId, $faculty);

        $allocation ??= new SubjectAllocation;
        $allocation->fill([
            'academic_year_id' => $division->academic_year_id,
            'division_id' => $division->id,
            'subject_id' => $subject->id,
            'batch_id' => $batchId,
            'faculty_id' => $faculty->id,
        ]);

        try {
            DB::transaction(function () use ($allocation): void {
                $facultyChanged = $allocation->exists && $allocation->isDirty('faculty_id');
                $allocation->save();

                if ($facultyChanged) {
                    $this->timetable->reassignFaculty($allocation); // its lectures move to the new faculty, if free
                }
            });
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE) {
                throw new AcademicSetupException('This subject is already allocated to that division'.($batchId ? ' batch' : '').' for '.$division->academicYear->name.'.');
            }

            throw $e;
        }

        return $allocation;
    }

    private function assertConsistent(?SubjectAllocation $existing, Division $division, Subject $subject, ?int $batchId, Faculty $faculty): void
    {
        if ($subject->course_id !== $division->course_id || $subject->semester_id !== $division->semester_id) {
            throw new AcademicSetupException('The subject does not belong to this division\'s course and semester.');
        }

        if ($batchId !== null && ! Batch::query()->whereKey($batchId)->where('division_id', $division->id)->exists()) {
            throw new AcademicSetupException('The batch does not belong to this division.');
        }

        // Lectures and attendance already point at this allocation: only the faculty may change.
        if ($existing !== null && ($existing->division_id !== $division->id || $existing->subject_id !== $subject->id || $existing->batch_id !== $batchId)
            && (TimetableEntry::query()->where('subject_allocation_id', $existing->id)->exists() || AttendanceSession::query()->where('subject_allocation_id', $existing->id)->exists())) {
            throw new AcademicSetupException('This allocation is used in the timetable or attendance: only its faculty can be changed. Create a new allocation instead.');
        }

        // Unchanged values may stay on an edited allocation even if they were deactivated since.
        $isNew = fn (string $key, int $id): bool => $existing === null || $existing->getAttribute($key) !== $id;

        if ($isNew('division_id', $division->id) && ! $division->is_active) {
            throw new AcademicSetupException('This division is inactive.');
        }

        if ($isNew('subject_id', $subject->id) && ! $subject->is_active) {
            throw new AcademicSetupException('This subject is inactive.');
        }

        if ($isNew('faculty_id', $faculty->id) && ($faculty->status !== EmploymentStatus::Active || ! in_array($faculty->user->status, [UserStatus::Active, UserStatus::Invited], true))) {
            throw new AcademicSetupException('This faculty member is not active.');
        }
    }
}
