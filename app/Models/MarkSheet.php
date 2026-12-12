<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\MarkStatus;
use App\Enums\RoleName;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\MarkSheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Workflow unit: one scheduled subject of one division in one exam.
 *
 * @property int $id
 * @property int $exam_id
 * @property int $subject_id
 * @property int $division_id
 * @property MarkStatus $status
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_at
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property string|null $return_comment
 * @property string|null $reopen_reason
 * @property Carbon $updated_at
 * @property-read Exam $exam
 * @property-read Subject $subject
 * @property-read Division $division
 * @property-read User|null $submitter
 * @property-read User|null $verifier
 * @property-read Collection<int, Mark> $marks
 *
 * @implements VisibleTo<MarkSheet>
 */
#[Fillable(['exam_id', 'subject_id', 'division_id', 'status', 'submitted_by', 'submitted_at', 'verified_by', 'verified_at', 'return_comment', 'reopen_reason'])]
class MarkSheet extends Model implements VisibleTo
{
    /** @use HasFactory<MarkSheetFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => MarkStatus::class,
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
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

    /** @return BelongsTo<Division, $this> */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return HasMany<Mark, $this> */
    public function marks(): HasMany
    {
        return $this->hasMany(Mark::class);
    }

    /**
     * @param  Builder<MarkSheet>  $query
     * @return Builder<MarkSheet>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $departmentId = $user->hasRole(RoleName::Hod->value) ? $user->headedDepartmentId() : null;
        $facultyId = $user->hasRole(RoleName::Faculty->value) ? $user->faculty()->value('id') : null;

        if ($departmentId === null && $facultyId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($departmentId, $facultyId): void {
            if ($departmentId !== null) {
                $q->orWhereHas('subject.course', fn (Builder $c) => $c->where('department_id', $departmentId));
            }

            if ($facultyId !== null) {
                $q->orWhereExists(function ($sub) use ($facultyId): void {
                    $sub->selectRaw('1')
                        ->from('subject_allocations as sa')
                        ->join('exams as e', 'e.academic_year_id', '=', 'sa.academic_year_id')
                        ->whereColumn('e.id', 'mark_sheets.exam_id')
                        ->whereColumn('sa.subject_id', 'mark_sheets.subject_id')
                        ->whereColumn('sa.division_id', 'mark_sheets.division_id')
                        ->where('sa.faculty_id', $facultyId);
                });
            }
        });
    }
}
