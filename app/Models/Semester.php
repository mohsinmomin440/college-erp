<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\SemesterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $course_id
 * @property int $number
 * @property string $name
 * @property bool $is_active
 * @property-read Course $course
 */
#[Fillable(['course_id', 'number', 'name', 'is_active'])]
class Semester extends Model implements HasDependents
{
    /** @use HasFactory<SemesterFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['number' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<Subject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    /** @return HasMany<Division, $this> */
    public function divisions(): HasMany
    {
        return $this->hasMany(Division::class);
    }

    public function dependents(): array
    {
        return [
            'subjects' => $this->subjects(),
            'divisions' => $this->divisions(),
            'students' => $this->hasMany(Student::class, 'current_semester_id')->withTrashed(),
            'enrollment records' => $this->hasMany(StudentEnrollment::class),
            'exams' => $this->hasMany(Exam::class),
        ];
    }

    public function displayName(): string
    {
        return $this->name;
    }

    /**
     * Semesters of one course, or every course ("BCA · Semester 1") when $courseId is null.
     *
     * @return array<int, string> id => label
     */
    public static function options(?int $courseId = null, bool $activeOnly = false): array
    {
        return static::query()
            ->with('course:id,code')
            ->when($courseId !== null, fn ($q) => $q->where('course_id', $courseId))
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('course_id')->orderBy('number')
            ->get()
            ->mapWithKeys(fn (self $s): array => [$s->id => $courseId === null ? $s->course->code.' · '.$s->name : $s->name])
            ->all();
    }
}
