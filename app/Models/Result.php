<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\ResultStatus;
use App\Enums\RoleName;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\ResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $student_id
 * @property int $exam_id
 * @property int $semester_id
 * @property string $total_marks
 * @property int $max_marks
 * @property string $percentage
 * @property string|null $sgpa
 * @property ResultStatus $result_status
 * @property int $backlog_count
 * @property Carbon $computed_at
 * @property Carbon|null $published_at
 * @property Carbon|null $revised_at
 * @property string|null $withheld_reason
 * @property string $verification_id
 * @property-read Student $student
 * @property-read Exam $exam
 * @property-read Semester $semester
 * @property-read Collection<int, ResultSubject> $subjects
 *
 * @implements VisibleTo<Result>
 */
#[Fillable([
    'student_id', 'exam_id', 'semester_id', 'total_marks', 'max_marks', 'percentage',
    'sgpa', 'result_status', 'backlog_count', 'computed_at', 'published_at', 'revised_at',
    'withheld_reason', 'verification_id',
])]
class Result extends Model implements VisibleTo
{
    /** @use HasFactory<ResultFactory> */
    use HasAuditTrail, HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $result): void {
            if ($result->verification_id === '' || ! isset($result->verification_id)) {
                $result->verification_id = (string) Str::ulid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'total_marks' => 'decimal:2',
            'max_marks' => 'integer',
            'percentage' => 'decimal:2',
            'sgpa' => 'decimal:2',
            'result_status' => ResultStatus::class,
            'backlog_count' => 'integer',
            'computed_at' => 'datetime',
            'published_at' => 'datetime',
            'revised_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return HasMany<ResultSubject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(ResultSubject::class)->orderBy('subject_id');
    }

    public function isPublishedAndVisible(): bool
    {
        return $this->published_at !== null && $this->result_status !== ResultStatus::Withheld;
    }

    /**
     * Visibility (Phase 5B §4.8): Admin all; HOD department; Faculty students of
     * allocated divisions; Student/Parent own published, non-withheld only.
     *
     * @param  Builder<Result>  $query
     * @return Builder<Result>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $departmentId = $user->hasRole(RoleName::Hod->value) ? $user->headedDepartmentId() : null;
        $facultyId = $user->hasRole(RoleName::Faculty->value) ? $user->faculty()->value('id') : null;
        $isStudent = $user->hasRole(RoleName::Student->value);
        $isParent = $user->hasRole(RoleName::Parent->value);

        if ($departmentId === null && $facultyId === null && ! $isStudent && ! $isParent) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $departmentId, $facultyId, $isStudent, $isParent): void {
            if ($departmentId !== null) {
                $q->orWhereHas('semester.course', fn (Builder $c) => $c->where('department_id', $departmentId));
            }

            if ($facultyId !== null) {
                $divisionIds = SubjectAllocation::query()->where('faculty_id', $facultyId)->select('division_id');
                $q->orWhereHas('student', function (Builder $s) use ($divisionIds): void {
                    $s->whereIn('division_id', $divisionIds)
                        ->orWhereHas('enrollments', fn (Builder $e) => $e->whereIn('division_id', $divisionIds));
                });
            }

            if ($isStudent) {
                $q->orWhere(function (Builder $sq) use ($user): void {
                    $sq->whereHas('student', fn (Builder $s) => $s->where('user_id', $user->getKey()))
                        ->whereNotNull('published_at')
                        ->where('result_status', '!=', ResultStatus::Withheld->value);
                });
            }

            if ($isParent) {
                $q->orWhere(function (Builder $pq) use ($user): void {
                    $pq->whereHas('student.guardians', fn (Builder $g) => $g->where('guardians.user_id', $user->getKey()))
                        ->whereNotNull('published_at')
                        ->where('result_status', '!=', ResultStatus::Withheld->value);
                });
            }
        });
    }
}
