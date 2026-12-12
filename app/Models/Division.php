<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Enums\StudentStatus;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\DivisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A class of one semester in one academic year ("BCA Sem 1 · A").
 *
 * @property int $id
 * @property int $course_id
 * @property int $semester_id
 * @property int $academic_year_id
 * @property string $name
 * @property int $capacity
 * @property bool $is_active
 * @property-read Course $course
 * @property-read Semester $semester
 * @property-read AcademicYear $academicYear
 */
#[Fillable(['course_id', 'semester_id', 'academic_year_id', 'name', 'capacity', 'is_active'])]
class Division extends Model implements HasDependents
{
    /** @use HasFactory<DivisionFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return HasMany<Batch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class)->orderBy('name');
    }

    /** @return HasMany<SubjectAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(SubjectAllocation::class);
    }

    /** @return HasMany<Student, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    /** Seats in use: active students placed in this division. */
    public function seatsTaken(): int
    {
        return $this->students()->where('status', StudentStatus::Active)->count();
    }

    /** Batches are pure children; their allocations are division allocations too. */
    public function dependents(): array
    {
        return [
            'subject allocations' => $this->allocations(),
            'students' => $this->students()->withTrashed(),
            'enrollment records' => $this->enrollments(),
            'timetable entries' => TimetableEntry::query()->where('division_id', $this->id),
            'mark sheets' => $this->hasMany(MarkSheet::class),
        ];
    }

    public function displayName(): string
    {
        return 'Division '.$this->name;
    }

    /** "BCA Sem 1 · A" — needs course + semester loaded. */
    public function label(): string
    {
        return $this->course->code.' Sem '.$this->semester->number.' · '.$this->name;
    }

    /** @return array<int, string> id => label, for one academic year */
    public static function options(?int $academicYearId, bool $activeOnly = false): array
    {
        if ($academicYearId === null) {
            return [];
        }

        return static::query()
            ->with(['course:id,code', 'semester:id,number'])
            ->where('academic_year_id', $academicYearId)
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('course_id')->orderBy('semester_id')->orderBy('name')
            ->get()
            ->mapWithKeys(fn (self $d): array => [$d->id => $d->label()])
            ->all();
    }
}
