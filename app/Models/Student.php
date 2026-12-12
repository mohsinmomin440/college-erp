<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\Gender;
use App\Enums\RoleName;
use App\Enums\StudentCategory;
use App\Enums\StudentStatus;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $enrollment_no
 * @property int|null $admission_id
 * @property int $course_id
 * @property int $current_semester_id
 * @property int|null $division_id
 * @property int $academic_year_id admission year
 * @property string|null $phone
 * @property Carbon $dob
 * @property Gender $gender
 * @property StudentCategory $category
 * @property string|null $blood_group
 * @property string $address_line
 * @property string $city
 * @property string $state
 * @property string $pincode
 * @property int|null $photo_upload_id
 * @property StudentStatus $status
 * @property-read User $user
 * @property-read Course $course
 * @property-read Semester $currentSemester
 * @property-read Division|null $division
 * @property-read AcademicYear $academicYear
 *
 * @implements VisibleTo<Student>
 */
#[Fillable([
    'user_id', 'enrollment_no', 'admission_id', 'course_id', 'current_semester_id', 'division_id', 'academic_year_id',
    'phone', 'dob', 'gender', 'category', 'blood_group', 'address_line', 'city', 'state', 'pincode', 'photo_upload_id', 'status',
])]
class Student extends Model implements VisibleTo
{
    /** @use HasFactory<StudentFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'gender' => Gender::class,
            'category' => StudentCategory::class,
            'status' => StudentStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Admission, $this> */
    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function currentSemester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'current_semester_id');
    }

    /** @return BelongsTo<Division, $this> */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Upload, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'photo_upload_id');
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    /** @return HasMany<StudentFee, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(StudentFee::class);
    }

    /** @return HasMany<HallTicket, $this> */
    public function hallTickets(): HasMany
    {
        return $this->hasMany(HallTicket::class);
    }

    /** @return HasMany<Result, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    /** @return HasMany<CgpaSnapshot, $this> */
    public function cgpaSnapshots(): HasMany
    {
        return $this->hasMany(CgpaSnapshot::class);
    }

    /** @return HasMany<RevaluationRequest, $this> */
    public function revaluationRequests(): HasMany
    {
        return $this->hasMany(RevaluationRequest::class);
    }

    /** @return HasMany<CertificateRequest, $this> */
    public function certificateRequests(): HasMany
    {
        return $this->hasMany(CertificateRequest::class);
    }

    /** @return BelongsToMany<Guardian, $this> */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class)->withPivot('is_primary')->withTimestamps();
    }

    /** @return BelongsToMany<Batch, $this> */
    public function batches(): BelongsToMany
    {
        return $this->belongsToMany(Batch::class, 'student_batches')->withTimestamps();
    }

    /**
     * Roadmap 5.5: Admin and Accountant all; HOD their department's courses;
     * Faculty the divisions they teach; Student themself; Parent their children.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value, RoleName::Accountant->value])) {
            return $query;
        }

        $departmentId = $user->hasRole(RoleName::Hod->value) ? $user->headedDepartmentId() : null;
        $isFaculty = $user->hasRole(RoleName::Faculty->value);
        $isStudent = $user->hasRole(RoleName::Student->value);
        $isParent = $user->hasRole(RoleName::Parent->value);

        if ($departmentId === null && ! $isFaculty && ! $isStudent && ! $isParent) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $departmentId, $isFaculty, $isStudent, $isParent): void {
            if ($departmentId !== null) {
                $q->orWhereHas('course', fn (Builder $c) => $c->where('department_id', $departmentId));
            }

            if ($isFaculty) {
                $q->orWhereIn('division_id', SubjectAllocation::query()->select('division_id')
                    ->whereHas('faculty', fn (Builder $f) => $f->where('user_id', $user->getKey())));
            }

            if ($isStudent) {
                $q->orWhere('user_id', $user->getKey());
            }

            if ($isParent) {
                $q->orWhereHas('guardians', fn (Builder $g) => $g->where('guardians.user_id', $user->getKey()));
            }
        });
    }

    /** "Aarav Patel (2026BCA0001)" — needs user loaded. */
    public function label(): string
    {
        return $this->user->name.' ('.$this->enrollment_no.')';
    }
}
