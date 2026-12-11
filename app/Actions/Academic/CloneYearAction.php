<?php

declare(strict_types=1);

namespace App\Actions\Academic;

use App\DTOs\CloneYearResult;
use App\Enums\EmploymentStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\AcademicSetupException;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Division;
use App\Models\SubjectAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Clone year" (Module 3): copy the active divisions, their batches and their
 * subject allocations from one academic year into another.
 *
 * - Idempotent: what already exists in the target year is kept as it is
 *   (an existing allocation keeps its faculty), so running it twice adds nothing.
 * - Allocations whose subject is inactive or whose faculty is no longer active
 *   are skipped and counted.
 * - $dryRun runs everything inside a transaction and rolls it back (preview).
 * - Timetable entries are copied too once the timetable exists (Phase 3).
 */
final class CloneYearAction
{
    /**
     * @throws AcademicSetupException
     */
    public function execute(AcademicYear $from, AcademicYear $to, User $actor, bool $dryRun = false): CloneYearResult
    {
        if ($from->is($to)) {
            throw new AcademicSetupException('Choose two different academic years.');
        }

        if (! $to->is_active) {
            throw new AcademicSetupException('The target academic year is inactive.');
        }

        DB::beginTransaction();

        try {
            $result = $this->copy($from, $to, $dryRun);

            if ($dryRun) {
                DB::rollBack();
            } else {
                activity('audit')->causedBy($actor)->performedOn($to)->event('clone_year')
                    ->withProperties(['from_year_id' => $from->id, 'result' => (array) $result])
                    ->log('Academic year cloned from '.$from->name.' into '.$to->name);
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $result;
    }

    private function copy(AcademicYear $from, AcademicYear $to, bool $dryRun): CloneYearResult
    {
        $counts = array_fill_keys(['divisionsCreated', 'divisionsExisting', 'batchesCreated', 'allocationsCreated', 'allocationsExisting', 'allocationsSkipped'], 0);

        $divisions = Division::query()
            ->where('academic_year_id', $from->id)
            ->where('is_active', true)
            ->with(['batches' => fn ($q) => $q->where('is_active', true), 'allocations.subject', 'allocations.faculty.user'])
            ->get();

        foreach ($divisions as $source) {
            $target = Division::query()->firstOrCreate(
                ['semester_id' => $source->semester_id, 'academic_year_id' => $to->id, 'name' => $source->name],
                ['course_id' => $source->course_id, 'capacity' => $source->capacity],
            );
            $counts[$target->wasRecentlyCreated ? 'divisionsCreated' : 'divisionsExisting']++;

            $batchMap = [];

            foreach ($source->batches as $batch) {
                $copy = Batch::query()->firstOrCreate(['division_id' => $target->id, 'name' => $batch->name]);
                $batchMap[$batch->id] = $copy->id;
                $counts['batchesCreated'] += $copy->wasRecentlyCreated ? 1 : 0;
            }

            foreach ($source->allocations as $allocation) {
                $usable = $allocation->subject->is_active
                    && $allocation->faculty->status === EmploymentStatus::Active
                    && ! $allocation->faculty->trashed()
                    && in_array($allocation->faculty->user->status, [UserStatus::Active, UserStatus::Invited], true)
                    && ($allocation->batch_id === null || isset($batchMap[$allocation->batch_id]));

                if (! $usable) {
                    $counts['allocationsSkipped']++;

                    continue;
                }

                $copy = SubjectAllocation::query()->firstOrCreate(
                    [
                        'academic_year_id' => $to->id,
                        'subject_id' => $allocation->subject_id,
                        'division_id' => $target->id,
                        'batch_id' => $allocation->batch_id === null ? null : $batchMap[$allocation->batch_id],
                    ],
                    ['faculty_id' => $allocation->faculty_id],
                );
                $counts[$copy->wasRecentlyCreated ? 'allocationsCreated' : 'allocationsExisting']++;
            }
        }

        return new CloneYearResult($dryRun, ...$counts);
    }
}
