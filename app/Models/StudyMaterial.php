<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Concerns\HasAuditTrail;
use App\Policies\TimetablePolicy;
use Database\Factories\StudyMaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Study material uploaded for a subject in an academic year (Module 13 / Phase 6B).
 *
 * @property int $id
 * @property int $subject_id
 * @property int $academic_year_id
 * @property string $title
 * @property string|null $description
 * @property int $upload_id
 * @property int $uploaded_by
 * @property-read Subject $subject
 * @property-read AcademicYear $academicYear
 * @property-read Upload $upload
 * @property-read User $uploader
 *
 * @implements VisibleTo<StudyMaterial>
 */
#[Fillable(['subject_id', 'academic_year_id', 'title', 'description', 'upload_id', 'uploaded_by'])]
class StudyMaterial extends Model implements VisibleTo
{
    /** @use HasFactory<StudyMaterialFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Upload, $this> */
    public function upload(): BelongsTo
    {
        return $this->belongsTo(Upload::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Visibility (Phase 6B §4.2):
     * - Admin / Super Admin: all
     * - HOD: subjects in their department's courses
     * - Faculty: subjects they are allocated to (in the material's year) or materials they uploaded
     * - Student (not dropped/tc_issued): enrolled (active/detained) in that subject's semester in that academic year
     * - Parent: never (returns none)
     *
     * @param  Builder<StudyMaterial>  $query
     * @return Builder<StudyMaterial>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $hodDepts = TimetablePolicy::hodDepartmentIds($user);
        $facultyId = $user->hasRole(RoleName::Faculty->value) ? $user->faculty()->value('id') : null;
        $studentId = $user->hasRole(RoleName::Student->value)
            ? Student::query()->where('user_id', $user->getKey())
                ->whereNotIn('status', [StudentStatus::Dropped->value, StudentStatus::TcIssued->value])
                ->value('id')
            : null;

        if ($hodDepts === [] && $facultyId === null && $studentId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $hodDepts, $facultyId, $studentId): void {
            if ($hodDepts !== []) {
                $q->orWhereHas('subject.course', fn (Builder $c) => $c->whereIn('department_id', $hodDepts));
            }

            if ($facultyId !== null) {
                $q->orWhere('uploaded_by', $user->getKey())
                    ->orWhereExists(function ($sub) use ($facultyId): void {
                        $sub->selectRaw('1')
                            ->from('subject_allocations as sa')
                            ->whereColumn('sa.subject_id', 'study_materials.subject_id')
                            ->whereColumn('sa.academic_year_id', 'study_materials.academic_year_id')
                            ->where('sa.faculty_id', $facultyId);
                    });
            }

            if ($studentId !== null) {
                $q->orWhereExists(function ($sub) use ($studentId): void {
                    $sub->selectRaw('1')
                        ->from('subjects as s')
                        ->join('student_enrollments as se', 'se.semester_id', '=', 's.semester_id')
                        ->whereColumn('s.id', 'study_materials.subject_id')
                        ->whereColumn('se.academic_year_id', 'study_materials.academic_year_id')
                        ->where('se.student_id', (int) $studentId)
                        ->whereIn('se.status', [EnrollmentStatus::Active->value, EnrollmentStatus::Detained->value]);
                });
            }
        });
    }
}
