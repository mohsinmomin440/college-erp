<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdmissionStatus;
use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\StudentCategory;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\AdmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An application from the public admission form (Module 5).
 *
 * @property int $id
 * @property string $application_no
 * @property int $academic_year_id
 * @property int $course_id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property Carbon $dob
 * @property Gender $gender
 * @property StudentCategory $category
 * @property string|null $blood_group
 * @property string $address_line
 * @property string $city
 * @property string $state
 * @property string $pincode
 * @property string|null $previous_school
 * @property string $previous_marks
 * @property string $guardian_name
 * @property GuardianRelation $guardian_relation
 * @property string $guardian_phone
 * @property string|null $guardian_email
 * @property string|null $guardian_occupation
 * @property AdmissionStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $remarks
 * @property int|null $student_id
 * @property Carbon $created_at
 * @property-read Course $course
 * @property-read AcademicYear $academicYear
 * @property-read Student|null $student
 */
#[Fillable([
    'application_no', 'academic_year_id', 'course_id', 'name', 'email', 'phone', 'dob', 'gender', 'category',
    'blood_group', 'address_line', 'city', 'state', 'pincode', 'previous_school', 'previous_marks',
    'guardian_name', 'guardian_relation', 'guardian_phone', 'guardian_email', 'guardian_occupation',
    'status', 'remarks', 'submitted_ip',
])]
class Admission extends Model
{
    /** @use HasFactory<AdmissionFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'gender' => Gender::class,
            'category' => StudentCategory::class,
            'guardian_relation' => GuardianRelation::class,
            'status' => AdmissionStatus::class,
            'previous_marks' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<AdmissionDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(AdmissionDocument::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Submitter IP is kept out of the audit log.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return ['submitted_ip'];
    }
}
