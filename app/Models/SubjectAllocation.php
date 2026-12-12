<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Contracts\VisibleTo;
use App\Enums\RoleName;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\SubjectAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Faculty teaches subject to a division (or one batch of it) in a year.
 * Unique per (year, subject, division, batch) — see the migration's batch_key.
 *
 * @property int $id
 * @property int $academic_year_id
 * @property int $subject_id
 * @property int $division_id
 * @property int|null $batch_id
 * @property int $faculty_id
 * @property-read Subject $subject
 * @property-read Division $division
 * @property-read Batch|null $batch
 * @property-read Faculty $faculty
 *
 * @implements VisibleTo<SubjectAllocation>
 */
#[Fillable(['academic_year_id', 'subject_id', 'division_id', 'batch_id', 'faculty_id'])]
class SubjectAllocation extends Model implements HasDependents, VisibleTo
{
    /** @use HasFactory<SubjectAllocationFactory> */
    use HasAuditTrail, HasFactory;

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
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

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<Faculty, $this> */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class)->withTrashed();
    }

    /**
     * Admin: all. HOD: allocations of their department's courses + their own.
     * Faculty: their own. Anybody else: none (roadmap 5.5).
     *
     * @param  Builder<SubjectAllocation>  $query
     * @return Builder<SubjectAllocation>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $ownFaculty = fn (Builder $f) => $f->where('user_id', $user->getKey());
        $departmentId = $user->hasRole(RoleName::Hod->value) ? $user->headedDepartmentId() : null;

        if ($departmentId !== null) {
            return $query->where(fn (Builder $q) => $q
                ->whereHas('faculty', $ownFaculty)
                ->orWhereHas('subject.course', fn (Builder $c) => $c->where('department_id', $departmentId)));
        }

        if ($user->hasRole(RoleName::Faculty->value)) {
            return $query->whereHas('faculty', $ownFaculty);
        }

        return $query->whereRaw('1 = 0');
    }

    /** Marks join this list in Phase 5. */
    public function dependents(): array
    {
        return [
            'timetable entries' => TimetableEntry::query()->where('subject_allocation_id', $this->id),
            'attendance sessions' => AttendanceSession::query()->where('subject_allocation_id', $this->id),
            'assignments' => Assignment::query()->where('subject_allocation_id', $this->id),
        ];
    }

    public function deletionBlocker(): ?string
    {
        return null;
    }

    public function deactivationBlocker(): ?string
    {
        return null;
    }

    public function displayName(): string
    {
        return 'Subject allocation';
    }
}
