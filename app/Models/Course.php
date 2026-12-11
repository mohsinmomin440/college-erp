<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasDependents;
use App\Models\Concerns\HasAuditTrail;
use App\Models\Concerns\IsMasterData;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $department_id
 * @property string $name
 * @property string $code
 * @property int $duration_years
 * @property int $total_semesters
 * @property int|null $credits_required
 * @property bool $is_active
 */
#[Fillable(['department_id', 'name', 'code', 'duration_years', 'total_semesters', 'credits_required', 'is_active'])]
class Course extends Model implements HasDependents
{
    /** @use HasFactory<CourseFactory> */
    use HasAuditTrail, HasFactory, IsMasterData;

    protected function casts(): array
    {
        return [
            'duration_years' => 'integer',
            'total_semesters' => 'integer',
            'credits_required' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<Semester, $this> */
    public function semesters(): HasMany
    {
        return $this->hasMany(Semester::class)->orderBy('number');
    }

    /** @return HasMany<Subject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    /** @return HasMany<Division, $this> */
    public function divisions(): HasMany
    {
        return $this->hasMany(Division::class);
    }

    /** Semesters are pure children (deleted with the course); their users are counted here. */
    public function dependents(): array
    {
        return [
            'subjects' => $this->subjects(),
            'divisions' => $this->divisions(),
            'students' => $this->hasMany(Student::class)->withTrashed(),
            'admissions' => $this->hasMany(Admission::class),
        ];
    }

    public function displayName(): string
    {
        return 'Course '.$this->label();
    }

    /** "BCA — Bachelor of Computer Applications" */
    public function label(): string
    {
        return $this->code.' — '.$this->name;
    }

    /** @return array<int, string> id => label */
    public static function options(bool $activeOnly = false): array
    {
        return static::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('code')->get(['id', 'name', 'code'])
            ->mapWithKeys(fn (self $c): array => [$c->id => $c->label()])
            ->all();
    }
}
