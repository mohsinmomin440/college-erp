<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\RevaluationStatus;
use App\Enums\RoleName;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\RevaluationRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $exam_id
 * @property int $subject_id
 * @property int $result_id
 * @property int|null $fee_payment_id
 * @property string $reason
 * @property RevaluationStatus $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $remarks
 * @property string|null $old_external
 * @property string|null $new_external
 * @property-read Student $student
 * @property-read Exam $exam
 * @property-read Subject $subject
 * @property-read Result $result
 * @property-read User|null $decider
 *
 * @implements VisibleTo<RevaluationRequest>
 */
#[Fillable([
    'student_id', 'exam_id', 'subject_id', 'result_id', 'fee_payment_id', 'reason',
    'status', 'decided_by', 'decided_at', 'remarks', 'old_external', 'new_external',
])]
class RevaluationRequest extends Model implements VisibleTo
{
    /** @use HasFactory<RevaluationRequestFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => RevaluationStatus::class,
            'decided_at' => 'datetime',
            'old_external' => 'decimal:2',
            'new_external' => 'decimal:2',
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

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Result, $this> */
    public function result(): BelongsTo
    {
        return $this->belongsTo(Result::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @param  Builder<RevaluationRequest>  $query
     * @return Builder<RevaluationRequest>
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
                $q->orWhereHas('subject.course', fn (Builder $c) => $c->where('department_id', $departmentId));
            }

            if ($isStudent) {
                $q->orWhereHas('student', fn (Builder $s) => $s->where('user_id', $user->getKey()));
            }

            if ($isParent) {
                $q->orWhereHas('student.guardians', fn (Builder $g) => $g->where('guardians.user_id', $user->getKey()));
            }
        });
    }
}
