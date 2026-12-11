<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 * @property bool $is_active
 * @property int|null $hod_faculty_id
 */
#[Fillable(['name', 'code', 'is_active'])]
class Department extends Model implements HasDependents
{
    /** @use HasFactory<DepartmentFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Faculty, $this> */
    public function hod(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'hod_faculty_id');
    }

    /** @return HasMany<Faculty, $this> */
    public function faculties(): HasMany
    {
        return $this->hasMany(Faculty::class);
    }

    /** @return HasMany<Course, $this> */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function dependents(): array
    {
        return [
            'courses' => $this->courses(),
            // Soft-deleted faculty rows still reference the department.
            'faculty members' => $this->faculties()->withTrashed(),
        ];
    }

    public function displayName(): string
    {
        return 'Department '.$this->label();
    }

    /** "Computer Science (CS)" */
    public function label(): string
    {
        return $this->name.' ('.$this->code.')';
    }

    /** @return array<int, string> id => label */
    public static function options(bool $activeOnly = false): array
    {
        return static::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->get(['id', 'name', 'code'])
            ->mapWithKeys(fn (self $d): array => [$d->id => $d->label()])
            ->all();
    }
}
