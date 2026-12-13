<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Weekday;
use App\Models\Concerns\HasAuditTrail;
use Carbon\CarbonInterface;
use Database\Factories\TimetableEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One weekly lecture slot of a division (or batch): day + period → subject
 * allocation (faculty) + room, valid from effective_from to effective_to.
 *
 * @property int $id
 * @property int $academic_year_id
 * @property int $semester_id
 * @property int $division_id
 * @property int|null $batch_id
 * @property Weekday $day_of_week
 * @property int $period_id
 * @property int $subject_allocation_id
 * @property int $faculty_id
 * @property int|null $room_id
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property-read AcademicYear $academicYear
 * @property-read Division $division
 * @property-read Batch|null $batch
 * @property-read Period $period
 * @property-read SubjectAllocation $allocation
 * @property-read Faculty $faculty
 * @property-read Room|null $room
 */
#[Fillable(['academic_year_id', 'semester_id', 'division_id', 'batch_id', 'day_of_week', 'period_id', 'subject_allocation_id', 'faculty_id', 'room_id', 'effective_from', 'effective_to'])]
class TimetableEntry extends Model
{
    /** @use HasFactory<TimetableEntryFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return ['day_of_week' => Weekday::class, 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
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

    /** @return BelongsTo<SubjectAllocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(SubjectAllocation::class, 'subject_allocation_id');
    }

    /** @return BelongsTo<Faculty, $this> */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return HasMany<AttendanceSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class);
    }

    /**
     * Entries in force on $date (its weekday, inside the effective range).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOn(Builder $query, CarbonInterface $date): Builder
    {
        $day = $date->toDateString();

        return $query->where('day_of_week', $date->isoWeekday())
            ->where('effective_from', '<=', $day)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day));
    }

    /**
     * Entries whose range overlaps [$from, $to] (open ends allowed).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        $fromDay = $from->toDateString();

        return $query->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $fromDay))
            ->when($to !== null, fn (Builder $q) => $q->where('effective_from', '<=', $to?->toDateString()));
    }

    public function isFor(CarbonInterface $date): bool
    {
        return $this->day_of_week->value === $date->isoWeekday()
            && $this->effective_from->lte($date)
            && ($this->effective_to === null || $this->effective_to->gte($date));
    }
}
