<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RoleName;
use App\Enums\SessionStatus;
use Database\Factories\AttendanceSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One lecture whose attendance is taken. Unique per (allocation, division,
 * batch, date, period). marked_by is the allocated faculty or a substitute.
 *
 * @property int $id
 * @property int|null $timetable_entry_id
 * @property int $subject_allocation_id
 * @property int $division_id
 * @property int|null $batch_id
 * @property Carbon $date
 * @property int $period_id
 * @property int $marked_by
 * @property SessionStatus $status
 * @property Carbon|null $submitted_at
 * @property Carbon|null $locked_at
 * @property bool $is_extra
 * @property string|null $topic
 * @property Carbon $created_at
 * @property-read SubjectAllocation $allocation
 * @property-read Division $division
 * @property-read Batch|null $batch
 * @property-read Period $period
 * @property-read Faculty $marker
 * @property-read TimetableEntry|null $timetableEntry
 */
#[Fillable(['timetable_entry_id', 'subject_allocation_id', 'division_id', 'batch_id', 'date', 'period_id', 'marked_by', 'status', 'is_extra', 'topic'])]
class AttendanceSession extends Model
{
    /** @use HasFactory<AttendanceSessionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'status' => SessionStatus::class,
            'submitted_at' => 'datetime',
            'locked_at' => 'datetime',
            'is_extra' => 'boolean',
        ];
    }

    /** @return BelongsTo<SubjectAllocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(SubjectAllocation::class, 'subject_allocation_id');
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

    /** @return BelongsTo<Period, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    /** @return BelongsTo<Faculty, $this> */
    public function marker(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'marked_by');
    }

    /** @return BelongsTo<TimetableEntry, $this> */
    public function timetableEntry(): BelongsTo
    {
        return $this->belongsTo(TimetableEntry::class);
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'session_id');
    }

    /** Started but attendance never submitted (blocks deactivating the faculty). */
    public function isPending(): bool
    {
        return $this->status === SessionStatus::Open && $this->submitted_at === null;
    }

    /** The faculty edit window has passed (roadmap: 48 h, setting). */
    public function editWindowOver(): bool
    {
        return $this->created_at->copy()->addHours((int) setting('attendance.edit_window_hours', 48))->isPast();
    }

    /**
     * Sessions a user may see (5.5): Admin all; HOD own department's courses;
     * faculty the sessions they mark or whose allocation is theirs.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $facultyId = $user->faculty()->value('id');
        $departmentIds = $user->hasRole(RoleName::Hod->value)
            ? Department::query()->where('hod_faculty_id', $facultyId)->pluck('id')->all()
            : [];

        if ($facultyId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($facultyId, $departmentIds): void {
            $q->where('marked_by', $facultyId)
                ->orWhereHas('allocation', fn (Builder $a) => $a->where('faculty_id', $facultyId));

            if ($departmentIds !== []) {
                $q->orWhereHas('division.course', fn (Builder $c) => $c->whereIn('department_id', $departmentIds));
            }
        });
    }
}
