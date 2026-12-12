<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\VisibleTo;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Concerns\HasAuditTrail;
use App\Policies\TimetablePolicy;
use App\Support\SafeMarkdown;
use Database\Factories\AssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Faculty assignment attached to a SubjectAllocation (Module 13 / Phase 6B).
 *
 * @property int $id
 * @property int $subject_allocation_id
 * @property string $title
 * @property string|null $description
 * @property Carbon $due_at
 * @property int $max_marks
 * @property int|null $attachment_upload_id
 * @property bool $allow_late
 * @property int $created_by
 * @property-read SubjectAllocation $allocation
 * @property-read Upload|null $attachment
 * @property-read User $creator
 * @property-read Collection<int, AssignmentSubmission> $submissions
 *
 * @implements VisibleTo<Assignment>
 */
#[Fillable([
    'subject_allocation_id', 'title', 'description', 'due_at', 'max_marks',
    'attachment_upload_id', 'allow_late', 'created_by',
])]
class Assignment extends Model implements VisibleTo
{
    /** @use HasFactory<AssignmentFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'max_marks' => 'integer',
            'allow_late' => 'boolean',
        ];
    }

    /** @return BelongsTo<SubjectAllocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(SubjectAllocation::class, 'subject_allocation_id');
    }

    /** @return BelongsTo<Upload, $this> */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'attachment_upload_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<AssignmentSubmission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    public function descriptionHtml(): string
    {
        return SafeMarkdown::render($this->description);
    }

    public function isPastDue(): bool
    {
        return now()->gt($this->due_at);
    }

    /**
     * Visibility (Phase 6B §4.2–4.3):
     * - Admin/Super Admin: all
     * - HOD: allocations in their department's courses (+ own faculty allocations)
     * - Faculty: own allocations
     * - Student: assignments whose roster includes them (active/detained enrollment, not dropped/tc_issued)
     * - Parent: assignments whose roster includes any of their children
     *
     * @param  Builder<Assignment>  $query
     * @return Builder<Assignment>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $hodDepts = TimetablePolicy::hodDepartmentIds($user);
        $facultyId = $user->hasRole(RoleName::Faculty->value) ? $user->faculty()->value('id') : null;
        $isStudent = $user->hasRole(RoleName::Student->value);
        $isParent = $user->hasRole(RoleName::Parent->value);

        if ($hodDepts === [] && $facultyId === null && ! $isStudent && ! $isParent) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $hodDepts, $facultyId, $isStudent, $isParent): void {
            if ($hodDepts !== []) {
                $q->orWhereHas('allocation.subject.course', fn (Builder $c) => $c->whereIn('department_id', $hodDepts));
            }

            if ($facultyId !== null) {
                $q->orWhereHas('allocation', fn (Builder $a) => $a->where('faculty_id', $facultyId));
            }

            if ($isStudent || $isParent) {
                $studentIds = Student::query()
                    ->whereNotIn('status', [StudentStatus::Dropped->value, StudentStatus::TcIssued->value])
                    ->where(function (Builder $s) use ($user, $isStudent, $isParent): void {
                        if ($isStudent) {
                            $s->orWhere('user_id', $user->getKey());
                        }

                        if ($isParent) {
                            $s->orWhereHas('guardians', fn (Builder $g) => $g->where('guardians.user_id', $user->getKey()));
                        }
                    })
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                if ($studentIds !== []) {
                    $q->orWhereExists(function ($sub) use ($studentIds): void {
                        $sub->selectRaw('1')
                            ->from('subject_allocations as sa')
                            ->join('divisions as d', 'd.id', '=', 'sa.division_id')
                            ->join('student_enrollments as se', function ($join): void {
                                $join->on('se.academic_year_id', '=', 'sa.academic_year_id')
                                    ->on('se.semester_id', '=', 'd.semester_id')
                                    ->on('se.division_id', '=', 'sa.division_id');
                            })
                            ->whereColumn('sa.id', 'assignments.subject_allocation_id')
                            ->whereIn('se.student_id', $studentIds)
                            ->whereIn('se.status', [EnrollmentStatus::Active->value, EnrollmentStatus::Detained->value])
                            ->where(function ($batch): void {
                                $batch->whereNull('sa.batch_id')
                                    ->orWhereExists(function ($sb): void {
                                        $sb->selectRaw('1')
                                            ->from('student_batches as sb')
                                            ->whereColumn('sb.batch_id', 'sa.batch_id')
                                            ->whereColumn('sb.student_id', 'se.student_id');
                                    });
                            });
                    });
                }
            }
        });
    }

    /**
     * Assignments on $student's roster (enrollment active/detained, student not dropped/tc_issued).
     *
     * @param  Builder<Assignment>  $query
     * @return Builder<Assignment>
     */
    public function scopeForStudent(Builder $query, Student $student): Builder
    {
        if (in_array($student->status, [StudentStatus::Dropped, StudentStatus::TcIssued], true)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereExists(function ($sub) use ($student): void {
            $sub->selectRaw('1')
                ->from('subject_allocations as sa')
                ->join('divisions as d', 'd.id', '=', 'sa.division_id')
                ->join('student_enrollments as se', function ($join): void {
                    $join->on('se.academic_year_id', '=', 'sa.academic_year_id')
                        ->on('se.semester_id', '=', 'd.semester_id')
                        ->on('se.division_id', '=', 'sa.division_id');
                })
                ->whereColumn('sa.id', 'assignments.subject_allocation_id')
                ->where('se.student_id', $student->id)
                ->whereIn('se.status', [EnrollmentStatus::Active->value, EnrollmentStatus::Detained->value])
                ->where(function ($batch): void {
                    $batch->whereNull('sa.batch_id')
                        ->orWhereExists(function ($sb): void {
                            $sb->selectRaw('1')
                                ->from('student_batches as sb')
                                ->whereColumn('sb.batch_id', 'sa.batch_id')
                                ->whereColumn('sb.student_id', 'se.student_id');
                        });
                });
        });
    }
}
