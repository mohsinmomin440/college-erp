<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Exceptions\Domain\AcademicSetupException;
use App\Models\Batch;
use App\Models\Division;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Assigns enrolled students to practical batches within a division.
 *
 * Rule: a student belongs to at most one active batch per division. Reassigning
 * a student after batch-lecture attendance exists is allowed, preserves prior
 * attendance records, and returns a warning message for the UI.
 */
final class BatchAssignmentService
{
    /**
     * Assign a group of division students to one batch, replacing any prior batch
     * they held inside the same division.
     *
     * @param  list<int|string>  $studentIds
     * @return array{assigned: int, moved: int, warning: string|null}
     *
     * @throws AcademicSetupException
     */
    public function assign(Division $division, Batch $batch, array $studentIds, User $actor): array
    {
        $ids = array_values(array_unique(array_map(static fn (int|string $id): int => (int) $id, $studentIds)));

        if ($ids === []) {
            throw new AcademicSetupException(__('Select at least one student to assign.'));
        }

        if ($batch->division_id !== $division->id) {
            throw new AcademicSetupException(__('That batch does not belong to this division.'));
        }

        if (! $batch->is_active) {
            throw new AcademicSetupException(__('Cannot assign students to an inactive batch.'));
        }

        return DB::transaction(function () use ($division, $batch, $ids, $actor): array {
            $students = $this->lockAndValidateStudents($division, $ids);

            $divisionBatchIds = Batch::query()
                ->where('division_id', $division->id)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $existing = DB::table('student_batches')
                ->whereIn('student_id', $ids)
                ->whereIn('batch_id', $divisionBatchIds)
                ->get(['student_id', 'batch_id']);

            /** @var array<int, list<int>> $movedByOldBatch */
            $movedByOldBatch = [];
            $movedStudentIds = [];

            foreach ($existing as $row) {
                $oldBatchId = (int) $row->batch_id;
                $studentId = (int) $row->student_id;

                if ($oldBatchId !== $batch->id) {
                    $movedByOldBatch[$oldBatchId][] = $studentId;
                    $movedStudentIds[$studentId] = true;
                }
            }

            $warning = $this->attendanceWarning($division, $movedByOldBatch);

            DB::table('student_batches')
                ->whereIn('student_id', $ids)
                ->whereIn('batch_id', $divisionBatchIds)
                ->delete();

            $now = now();
            $inserts = array_map(static fn (int $studentId): array => [
                'batch_id' => $batch->id,
                'student_id' => $studentId,
                'created_at' => $now,
                'updated_at' => $now,
            ], $students);

            DB::table('student_batches')->insert($inserts);

            activity('audit')
                ->causedBy($actor)
                ->performedOn($division)
                ->event('batches_assigned')
                ->withProperties([
                    'batch_id' => $batch->id,
                    'batch_name' => $batch->name,
                    'student_count' => count($students),
                    'moved_count' => count($movedStudentIds),
                    'had_batch_attendance' => $warning !== null,
                ])
                ->log('Assigned students to batch '.$batch->name);

            return [
                'assigned' => count($students),
                'moved' => count($movedStudentIds),
                'warning' => $warning,
            ];
        });
    }

    /**
     * Explicit single-batch invariant guard: rejects passing multiple batches
     * for the same student inside one division.
     *
     * @param  list<int|string>  $batchIds
     * @return array{warning: string|null}
     *
     * @throws AcademicSetupException
     */
    public function syncForStudent(Division $division, Student $student, array $batchIds, User $actor): array
    {
        $uniqueBatchIds = array_values(array_unique(array_filter(
            array_map(static fn (int|string $id): int => (int) $id, $batchIds),
            static fn (int $id): bool => $id > 0,
        )));

        if (count($uniqueBatchIds) > 1) {
            throw new AcademicSetupException(__('A student can belong to at most one batch per division.'));
        }

        if ($uniqueBatchIds === []) {
            $result = $this->clear($division, [$student->id], $actor);

            return ['warning' => $result['warning']];
        }

        $batch = Batch::query()->findOrFail($uniqueBatchIds[0]);
        $result = $this->assign($division, $batch, [$student->id], $actor);

        return ['warning' => $result['warning']];
    }

    /**
     * Remove selected students from any batch within the division.
     *
     * @param  list<int|string>  $studentIds
     * @return array{cleared: int, warning: string|null}
     *
     * @throws AcademicSetupException
     */
    public function clear(Division $division, array $studentIds, User $actor): array
    {
        $ids = array_values(array_unique(array_map(static fn (int|string $id): int => (int) $id, $studentIds)));

        if ($ids === []) {
            throw new AcademicSetupException(__('Select at least one student to clear.'));
        }

        return DB::transaction(function () use ($division, $ids, $actor): array {
            $students = $this->lockAndValidateStudents($division, $ids);

            $divisionBatchIds = Batch::query()
                ->where('division_id', $division->id)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($divisionBatchIds === []) {
                return ['cleared' => 0, 'warning' => null];
            }

            $existing = DB::table('student_batches')
                ->whereIn('student_id', $students)
                ->whereIn('batch_id', $divisionBatchIds)
                ->get(['student_id', 'batch_id']);

            /** @var array<int, list<int>> $clearedByBatch */
            $clearedByBatch = [];
            foreach ($existing as $row) {
                $clearedByBatch[(int) $row->batch_id][] = (int) $row->student_id;
            }

            $warning = $this->attendanceWarning($division, $clearedByBatch);

            $deleted = DB::table('student_batches')
                ->whereIn('student_id', $students)
                ->whereIn('batch_id', $divisionBatchIds)
                ->delete();

            if ($deleted > 0) {
                activity('audit')
                    ->causedBy($actor)
                    ->performedOn($division)
                    ->event('batches_cleared')
                    ->withProperties([
                        'cleared_count' => $deleted,
                        'had_batch_attendance' => $warning !== null,
                    ])
                    ->log('Cleared batch assignments');
            }

            return ['cleared' => $deleted, 'warning' => $warning];
        });
    }

    /**
     * Lock target student rows and ensure all belong to the division in an enrolled state.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function lockAndValidateStudents(Division $division, array $ids): array
    {
        $students = Student::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($students->count() !== count($ids)) {
            throw new AcademicSetupException(__('One or more selected students could not be found.'));
        }

        foreach ($students as $student) {
            if ($student->division_id !== $division->id) {
                throw new AcademicSetupException(__('Student :no does not belong to this division.', ['no' => $student->enrollment_no]));
            }

            if (! $student->status->isEnrolled()) {
                throw new AcademicSetupException(__('Student :no is not currently enrolled.', ['no' => $student->enrollment_no]));
            }
        }

        return $students->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Check whether any moved/cleared student already has attendance recorded
     * for a practical session under their previous batch.
     *
     * @param  array<int, list<int>>  $studentsByOldBatch
     */
    private function attendanceWarning(Division $division, array $studentsByOldBatch): ?string
    {
        if ($studentsByOldBatch === []) {
            return null;
        }

        $hasAttendance = DB::table('attendance_records as ar')
            ->join('attendance_sessions as s', 's.id', '=', 'ar.session_id')
            ->where('s.division_id', $division->id)
            ->whereNotNull('s.batch_id')
            ->where(function ($query) use ($studentsByOldBatch): void {
                foreach ($studentsByOldBatch as $oldBatchId => $studentIds) {
                    $query->orWhere(fn ($sub) => $sub
                        ->where('s.batch_id', $oldBatchId)
                        ->whereIn('ar.student_id', $studentIds));
                }
            })
            ->exists();

        return $hasAttendance
            ? __('One or more moved students already have attendance recorded for previous batch lectures. Existing attendance records remain preserved under their original sessions.')
            : null;
    }
}
