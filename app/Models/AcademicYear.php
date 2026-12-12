<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\AcademicYearFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * "2026-27". Only one year is current (AcademicYearService::setCurrent, backed
 * by a unique generated column).
 *
 * @property int $id
 * @property string $name
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property bool $is_current
 * @property bool $is_active
 */
#[Fillable(['name', 'start_date', 'end_date', 'is_active'])]
class AcademicYear extends Model implements HasDependents
{
    /** @use HasFactory<AcademicYearFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Division, $this> */
    public function divisions(): HasMany
    {
        return $this->hasMany(Division::class);
    }

    /** @return HasMany<Holiday, $this> */
    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }

    /** @return HasMany<SubjectAllocation, $this> */
    public function subjectAllocations(): HasMany
    {
        return $this->hasMany(SubjectAllocation::class);
    }

    public function dependents(): array
    {
        return [
            'divisions' => $this->divisions(),
            'subject allocations' => $this->subjectAllocations(),
            'holidays' => $this->holidays(),
            'admissions' => $this->hasMany(Admission::class),
            'students' => $this->hasMany(Student::class)->withTrashed(),
            'enrollment records' => $this->hasMany(StudentEnrollment::class),
            'exams' => $this->hasMany(Exam::class),
        ];
    }

    public function deletionBlocker(): ?string
    {
        return $this->is_current ? 'The current academic year cannot be deleted. Make another year current first.' : null;
    }

    public function deactivationBlocker(): ?string
    {
        return $this->is_current ? 'The current academic year cannot be deactivated. Make another year current first.' : null;
    }

    public function displayName(): string
    {
        return 'Academic year '.$this->name;
    }

    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    /** @return array<int, string> id => name, newest first */
    public static function options(bool $activeOnly = false): array
    {
        return static::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderByDesc('start_date')
            ->pluck('name', 'id')
            ->all();
    }
}
