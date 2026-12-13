<?php

declare(strict_types=1);

namespace App\Actions\Students;

use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Exceptions\Domain\AdmissionException;
use App\Exceptions\Domain\DivisionFullException;
use App\Models\Admission;
use App\Models\Division;
use App\Models\Student;
use App\Models\User;
use App\Services\Dashboard\DashboardCache;
use App\Services\Students\StudentProvisioningService;
use Illuminate\Support\Facades\DB;

/**
 * Approve an application (roadmap 5.3-C) in one transaction: lock the
 * application → checks → StudentProvisioningService (seat, enrollment number,
 * user, student, enrollment, parent) → mark approved.
 *
 * Idempotent: approving an already approved application returns its student
 * and creates nothing (double click, two admins).
 */
final class ApproveAdmissionAction
{
    public function __construct(private readonly StudentProvisioningService $provisioning) {}

    /**
     * @throws AdmissionException
     * @throws DivisionFullException
     */
    public function execute(Admission $admission, Division $division, User $actor): Student
    {
        return DB::transaction(function () use ($admission, $division, $actor): Student {
            /** @var Admission $admission */
            $admission = Admission::query()->with('documents')->whereKey($admission->getKey())->lockForUpdate()->firstOrFail();

            if ($admission->status === AdmissionStatus::Approved && $admission->student_id !== null) {
                return Student::query()->findOrFail($admission->student_id);
            }

            if ($admission->status === AdmissionStatus::Rejected) {
                throw new AdmissionException('A rejected application cannot be approved.');
            }

            if ($division->course_id !== $admission->course_id || $division->academic_year_id !== $admission->academic_year_id) {
                throw new AdmissionException('Pick a division of the applied course in the admission year.');
            }

            $unverified = $admission->documents->filter(fn ($d) => $d->status !== DocumentStatus::Verified);

            if ($unverified->isNotEmpty()) {
                throw new AdmissionException('Verify every document first ('.$unverified->map(fn ($d) => $d->type->label())->implode(', ').').');
            }

            $photo = $admission->documents->first(fn ($d) => $d->type === DocumentType::Photo);

            $student = $this->provisioning->provision(
                StudentData::fromAdmission($admission),
                GuardianData::fromAdmission($admission),
                $division,
                $admission->id,
                $photo?->upload_id,
            );

            $admission->forceFill([
                'status' => AdmissionStatus::Approved,
                'student_id' => $student->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            DashboardCache::invalidate();

            return $student;
        });
    }
}
