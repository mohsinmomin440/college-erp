<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\DTOs\StudentData;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AdmissionException;
use App\Models\Division;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Dashboard\DashboardCache;
use Illuminate\Support\Facades\DB;

/**
 * Changes to an existing student (Module 5): personal details, moving to
 * another division of the same semester and year (capacity checked), and
 * dropping / re-admitting. Students are never deleted.
 */
final class StudentService
{
    public function __construct(
        private readonly DivisionSeatService $seats,
        private readonly AccountService $accounts,
    ) {}

    /**
     * @throws AdmissionException
     */
    public function update(Student $student, StudentData $data): Student
    {
        return DB::transaction(function () use ($student, $data): Student {
            $user = $student->user;

            if ($data->email !== null && User::withTrashed()->where('email', $data->email)->whereKeyNot($user->id)->exists()) {
                throw new AdmissionException('The email '.$data->email.' already belongs to another account.');
            }

            $user->fill(['name' => $data->name, 'email' => $data->email]);

            if ($user->isDirty('email')) {
                $user->email_verified_at = null; // proven again through the next invite / reset link
            }

            $user->save();
            $student->fill($data->studentAttributes())->save();

            return $student;
        });
    }

    /**
     * A student belongs to exactly one division per semester (Module 5): the
     * move stays inside the same semester and year and updates the enrollment row.
     *
     * @throws AdmissionException
     */
    public function moveToDivision(Student $student, Division $division): Student
    {
        if ($student->division_id === $division->id) {
            return $student;
        }

        return DB::transaction(function () use ($student, $division): Student {
            $enrollment = StudentEnrollment::query()
                ->where('student_id', $student->id)->where('status', EnrollmentStatus::Active)
                ->lockForUpdate()->first();

            if ($enrollment === null || $division->semester_id !== $enrollment->semester_id || $division->academic_year_id !== $enrollment->academic_year_id) {
                throw new AdmissionException('A student can only move to another division of the same semester and year.');
            }

            if (! $division->is_active) {
                throw new AdmissionException('Division '.$division->name.' is inactive.');
            }

            if ($student->status === StudentStatus::Active) {
                $this->seats->reserve($division);
            }

            $student->batches()->detach(); // batches belong to the old division
            $student->forceFill(['division_id' => $division->id])->save();
            $enrollment->forceFill(['division_id' => $division->id])->save();
            DashboardCache::invalidate();

            return $student;
        });
    }

    /**
     * Active → Dropped (account deactivated, sessions ended) and back.
     * Detained / passed out come from promotion; TC from certificates (Phase 5).
     *
     * @throws AdmissionException
     */
    public function changeStatus(Student $student, StudentStatus $status, User $actor): Student
    {
        $allowed = [StudentStatus::Active->value => StudentStatus::Dropped, StudentStatus::Dropped->value => StudentStatus::Active];

        if (($allowed[$student->status->value] ?? null) !== $status) {
            throw new AdmissionException(sprintf('A student cannot be changed from %s to %s here.', strtolower($student->status->label()), strtolower($status->label())));
        }

        return DB::transaction(function () use ($student, $status, $actor): Student {
            if ($status === StudentStatus::Active && $student->division !== null) {
                $this->seats->reserve($student->division);
            }

            $student->enrollments()
                ->whereIn('status', $status === StudentStatus::Dropped ? [EnrollmentStatus::Active] : [EnrollmentStatus::Left])
                ->latest('id')->limit(1)
                ->update(['status' => $status === StudentStatus::Dropped ? EnrollmentStatus::Left : EnrollmentStatus::Active]);

            $student->forceFill(['status' => $status])->save();

            $status === StudentStatus::Dropped
                ? $this->accounts->deactivate($student->user, $actor)
                : $this->accounts->reactivate($student->user, $actor);

            DashboardCache::invalidate();

            return $student;
        });
    }
}
