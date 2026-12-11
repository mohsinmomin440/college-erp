<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Events\StudentAdmitted;
use App\Exceptions\Domain\AdmissionException;
use App\Models\Division;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Core\NumberSequenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a student with everything that belongs to it (roadmap 5.3-C), in one
 * transaction: seat in the division (locked) → enrollment number → user (role
 * student, invited) → students row → enrollment history row → guardian link
 * (create or reuse by phone) → StudentAdmitted after commit.
 * Used by admission approval, the manual create form and the import.
 */
final class StudentProvisioningService
{
    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly DivisionSeatService $seats,
        private readonly GuardianService $guardians,
    ) {}

    /**
     * @throws AdmissionException
     */
    public function provision(StudentData $data, GuardianData $guardian, Division $division, ?int $admissionId = null, ?int $photoUploadId = null): Student
    {
        return DB::transaction(function () use ($data, $guardian, $division, $admissionId, $photoUploadId): Student {
            $division = $this->seats->reserve($division);

            if (! $division->is_active) {
                throw new AdmissionException('Division '.$division->label().' is inactive.');
            }

            if ($data->email !== null && User::withTrashed()->where('email', $data->email)->exists()) {
                throw new AdmissionException('The email '.$data->email.' already belongs to another account.');
            }

            $division->loadMissing('academicYear');
            $enrollmentNo = $this->nextEnrollmentNo($division);

            $user = User::query()->create([
                'name' => $data->name,
                'email' => $data->email,
                'login_id' => $enrollmentNo,
                'password' => Str::random(64), // unusable until the invite is accepted
                'status' => UserStatus::Invited,
                'must_change_password' => false,
            ]);
            $user->assignRole(RoleName::Student->value);

            $student = Student::query()->create([
                ...$data->studentAttributes(),
                'user_id' => $user->id,
                'enrollment_no' => $enrollmentNo,
                'admission_id' => $admissionId,
                'course_id' => $division->course_id,
                'current_semester_id' => $division->semester_id,
                'division_id' => $division->id,
                'academic_year_id' => $division->academic_year_id,
                'photo_upload_id' => $photoUploadId,
                'status' => StudentStatus::Active,
            ]);

            StudentEnrollment::query()->create([
                'student_id' => $student->id,
                'academic_year_id' => $division->academic_year_id,
                'semester_id' => $division->semester_id,
                'division_id' => $division->id,
                'status' => EnrollmentStatus::Active,
            ]);

            [$guardianModel, $newParentAccount] = $this->guardians->link($student, $guardian);

            StudentAdmitted::dispatch($student, $newParentAccount ? [(int) $guardianModel->user_id] : []);

            return $student;
        });
    }

    /**
     * Roadmap Module 5: {AdmYear}{CourseCode}{0001}, e.g. 2026BCA0001, counted per year + course.
     */
    private function nextEnrollmentNo(Division $division): string
    {
        $scope = $division->academicYear->start_date->format('Y').strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $division->course->code));
        $number = $this->sequences->next('enrollment', $scope);

        return $scope.str_pad((string) $number, (int) config('erp.formats.sequence_padding', 4), '0', STR_PAD_LEFT);
    }
}
