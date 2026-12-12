<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\RoleName;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\ExamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_year_id
 * @property int $semester_id
 * @property string $name
 * @property ExamType $type
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property ExamStatus $status
 * @property int|null $created_by
 * @property-read AcademicYear $academicYear
 * @property-read Semester $semester
 * @property-read User|null $creator
 * @property-read Collection<int, ExamSchedule> $schedules
 * @property-read Collection<int, HallTicket> $hallTickets
 * @property-read Collection<int, MarkSheet> $markSheets
 * @property-read Collection<int, Mark> $marks
 * @property-read Collection<int, Result> $results
 *
 * @implements VisibleTo<Exam>
 */
#[Fillable(['academic_year_id', 'semester_id', 'name', 'type', 'start_date', 'end_date', 'status', 'created_by'])]
class Exam extends Model implements VisibleTo
{
    /** @use HasFactory<ExamFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'type' => ExamType::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => ExamStatus::class,
        ];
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ExamSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(ExamSchedule::class)->orderBy('date')->orderBy('start_time');
    }

    /** @return HasMany<HallTicket, $this> */
    public function hallTickets(): HasMany
    {
        return $this->hasMany(HallTicket::class);
    }

    /** @return HasMany<MarkSheet, $this> */
    public function markSheets(): HasMany
    {
        return $this->hasMany(MarkSheet::class);
    }

    /** @return HasMany<Mark, $this> */
    public function marks(): HasMany
    {
        return $this->hasMany(Mark::class);
    }

    /** @return HasMany<Result, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    /**
     * @param  Builder<Exam>  $query
     * @return Builder<Exam>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $departmentId = $user->hasRole(RoleName::Hod->value) ? $user->headedDepartmentId() : null;
        $isStudent = $user->hasRole(RoleName::Student->value);
        $isParent = $user->hasRole(RoleName::Parent->value);

        if ($departmentId === null && ! $isStudent && ! $isParent) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $departmentId, $isStudent, $isParent): void {
            if ($departmentId !== null) {
                $q->orWhereHas('semester.course', fn (Builder $c) => $c->where('department_id', $departmentId));
            }

            if ($isStudent || $isParent) {
                $q->orWhere(function (Builder $sq) use ($user, $isStudent, $isParent): void {
                    $sq->where('status', '!=', ExamStatus::Draft->value)
                        ->whereHas('semester.divisions.enrollments', function (Builder $e) use ($user, $isStudent, $isParent): void {
                            $e->whereColumn('student_enrollments.academic_year_id', 'exams.academic_year_id')
                                ->whereHas('student', function (Builder $st) use ($user, $isStudent, $isParent): void {
                                    $st->where(function (Builder $or) use ($user, $isStudent, $isParent): void {
                                        if ($isStudent) {
                                            $or->orWhere('students.user_id', $user->getKey());
                                        }

                                        if ($isParent) {
                                            $or->orWhereHas('guardians', fn (Builder $g) => $g->where('guardians.user_id', $user->getKey()));
                                        }
                                    });
                                });
                        });
                });
            }
        });
    }

    public function label(): string
    {
        return $this->name.' ('.$this->type->label().')';
    }
}
