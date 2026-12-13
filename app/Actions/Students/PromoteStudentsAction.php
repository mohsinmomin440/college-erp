<?php

declare(strict_types=1);

namespace App\Actions\Students;

use App\DTOs\PromotionResult;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AdmissionException;
use App\Exceptions\Domain\DivisionFullException;
use App\Models\Division;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Dashboard\DashboardCache;
use App\Services\Students\DivisionSeatService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Semester-end promotion of one division (Module 5). For every active or
 * detained student whose current enrollment is in $from:
 *  - not in $detainedIds → the enrollment is closed (promoted) and a new one
 *    opens in $to (next semester), or, after the last semester, passed out;
 *  - in $detainedIds → stays in $from, marked detained.
 *
 * Result-based eligibility (pass / ATKT) is wired in Phase 5; until then the
 * Admin marks detained students by hand. A dry run computes the same rows and
 * rolls back. A second real run finds nobody left to promote (idempotent per
 * student + year + semester, also guarded by the unique index).
 */
final class PromoteStudentsAction
{
    public function __construct(private readonly DivisionSeatService $seats) {}

    /**
     * @param  list<int>  $detainedIds
     *
     * @throws AdmissionException
     * @throws DivisionFullException
     */
    public function execute(Division $from, ?Division $to, array $detainedIds, User $actor, bool $dryRun = true): PromotionResult
    {
        $this->assertTarget($from, $to);

        $rows = [];

        try {
            DB::transaction(function () use ($from, $to, $detainedIds, $actor, $dryRun, &$rows): void {
                Division::query()->whereKey($from->id)->lockForUpdate()->first();
                $students = $this->studentsIn($from);
                $promoting = $students->reject(fn (Student $s) => in_array($s->id, $detainedIds, true));

                if ($to !== null && $promoting->isNotEmpty()) {
                    $this->seats->reserve($to, $promoting->count());
                }

                foreach ($students as $student) {
                    $outcome = in_array($student->id, $detainedIds, true) ? 'detain' : ($to === null ? 'pass_out' : 'promote');
                    $this->apply($student, $outcome, $to);
                    $rows[] = ['student_id' => $student->id, 'enrollment_no' => $student->enrollment_no, 'name' => $student->user->name, 'outcome' => $outcome];
                }

                if ($dryRun) {
                    throw new DryRunRollback;
                }

                activity('audit')->causedBy($actor)->performedOn($from)->event('promotion')
                    ->withProperties(['to_division_id' => $to?->id, 'promoted' => count(array_filter($rows, fn ($r) => $r['outcome'] === 'promote')),
                        'detained' => count($detainedIds), 'passed_out' => count(array_filter($rows, fn ($r) => $r['outcome'] === 'pass_out'))])
                    ->log('Students of '.$from->label().' promoted');
            });
        } catch (DryRunRollback) {
            // every change of the dry run is rolled back
        }

        if (! $dryRun) {
            DashboardCache::invalidate();
        }

        return new PromotionResult($dryRun, $rows);
    }

    /**
     * Divisions a student of $from may move to: active, same course, next semester,
     * in the same or a later academic year. Empty after the last semester.
     *
     * @return Collection<int, Division>
     */
    public function targets(Division $from): Collection
    {
        $from->loadMissing(['semester', 'academicYear']);
        $next = $this->nextSemester($from);

        if ($next === null) {
            return new Collection;
        }

        return Division::query()->with(['course:id,code', 'semester:id,number', 'academicYear:id,name'])
            ->join('academic_years', 'academic_years.id', '=', 'divisions.academic_year_id')
            ->where('divisions.semester_id', $next->id)->where('divisions.is_active', true)
            ->where('academic_years.start_date', '>=', $from->academicYear->start_date)
            ->orderBy('academic_years.start_date')->orderBy('divisions.name')
            ->select('divisions.*')->get();
    }

    public function isLastSemester(Division $from): bool
    {
        return $this->nextSemester($from) === null;
    }

    /** @throws AdmissionException */
    private function assertTarget(Division $from, ?Division $to): void
    {
        if ($to === null) {
            if (! $this->isLastSemester($from)) {
                throw new AdmissionException('Choose the division of the next semester.');
            }

            return;
        }

        if (! $this->targets($from)->contains('id', $to->id)) {
            throw new AdmissionException('The target must be an active division of the next semester of the same course, in the same or a later year.');
        }
    }

    private function nextSemester(Division $from): ?Semester
    {
        $from->loadMissing('semester');

        return Semester::query()->where('course_id', $from->semester->course_id)->where('number', $from->semester->number + 1)->first();
    }

    /** @return Collection<int, Student> */
    private function studentsIn(Division $from): Collection
    {
        return Student::query()->with('user:id,name')
            ->where('division_id', $from->id)
            ->whereIn('status', [StudentStatus::Active, StudentStatus::Detained])
            ->whereHas('enrollments', fn ($q) => $q->where('division_id', $from->id)
                ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Detained]))
            ->orderBy('enrollment_no')->lockForUpdate()->get();
    }

    private function apply(Student $student, string $outcome, ?Division $to): void
    {
        $current = StudentEnrollment::query()->where('student_id', $student->id)->where('division_id', $student->division_id)
            ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Detained])->firstOrFail();

        if ($outcome === 'detain') {
            $current->forceFill(['status' => EnrollmentStatus::Detained])->save();
            $student->forceFill(['status' => StudentStatus::Detained])->save();

            return;
        }

        if ($outcome === 'pass_out') {
            $current->forceFill(['status' => EnrollmentStatus::Completed])->save();
            $student->forceFill(['status' => StudentStatus::PassedOut])->save();

            return;
        }

        if ($to === null) {
            throw new RuntimeException('Promotion needs a target division.');
        }

        $current->forceFill(['status' => EnrollmentStatus::Promoted])->save();
        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $to->academic_year_id,
            'semester_id' => $to->semester_id,
            'division_id' => $to->id,
            'status' => EnrollmentStatus::Active,
        ]);
        $student->batches()->detach();
        $student->forceFill(['status' => StudentStatus::Active, 'division_id' => $to->id, 'current_semester_id' => $to->semester_id])->save();
    }
}
