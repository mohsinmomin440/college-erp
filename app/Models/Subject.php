<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Enums\SubjectType;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Marks limits are whole marks: internal + external = subject total.
 *
 * @property int $id
 * @property int $course_id
 * @property int $semester_id
 * @property string $code
 * @property string $name
 * @property SubjectType $type
 * @property int $credits
 * @property int $internal_max
 * @property int $external_max
 * @property int $internal_pass
 * @property int $external_pass
 * @property int $total_pass
 * @property bool $is_active
 */
#[Fillable(['course_id', 'semester_id', 'code', 'name', 'type', 'credits', 'internal_max', 'external_max', 'internal_pass', 'external_pass', 'total_pass', 'is_active'])]
class Subject extends Model implements HasDependents
{
    /** @use HasFactory<SubjectFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return [
            'type' => SubjectType::class,
            'credits' => 'integer',
            'internal_max' => 'integer',
            'external_max' => 'integer',
            'internal_pass' => 'integer',
            'external_pass' => 'integer',
            'total_pass' => 'integer',
            'is_active' => 'boolean',
        ];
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

    /** @return HasMany<SubjectAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(SubjectAllocation::class);
    }

    public function dependents(): array
    {
        return [
            'subject allocations' => $this->allocations(),
            'exam schedules' => $this->hasMany(ExamSchedule::class),
            'marks' => $this->hasMany(Mark::class),
            'study materials' => $this->hasMany(StudyMaterial::class),
        ];
    }

    public function displayName(): string
    {
        return 'Subject '.$this->label();
    }

    /** "CS-301 Data Structures" */
    public function label(): string
    {
        return $this->code.' '.$this->name;
    }

    public function maxMarks(): int
    {
        return $this->internal_max + $this->external_max;
    }
}
