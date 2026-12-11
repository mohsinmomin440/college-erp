<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Models\Concerns\HasAuditTrail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a student studied in a given year + semester (promotion history).
 * Unique per (student, year, semester).
 *
 * @property int $id
 * @property int $student_id
 * @property int $academic_year_id
 * @property int $semester_id
 * @property int $division_id
 * @property EnrollmentStatus $status
 * @property-read AcademicYear $academicYear
 * @property-read Semester $semester
 * @property-read Division $division
 */
#[Fillable(['student_id', 'academic_year_id', 'semester_id', 'division_id', 'status'])]
class StudentEnrollment extends Model
{
    use HasAuditTrail;

    protected function casts(): array
    {
        return ['status' => EnrollmentStatus::class];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return BelongsTo<Division, $this> */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }
}
