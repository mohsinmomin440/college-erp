<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmploymentStatus;
use App\Enums\UserStatus;
use App\Models\Concerns\HasAuditTrail;
use Database\Factories\FacultyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $employee_code
 * @property int $department_id
 * @property string $designation
 * @property string|null $qualification
 * @property int|null $experience_years
 * @property Carbon|null $joining_date
 * @property EmploymentStatus $status
 * @property-read User $user
 * @property-read Department $department
 */
#[Fillable(['user_id', 'employee_code', 'department_id', 'designation', 'qualification', 'experience_years', 'joining_date', 'status'])]
class Faculty extends Model
{
    /** @use HasFactory<FacultyFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'experience_years' => 'integer',
            'status' => EmploymentStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<SubjectAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(SubjectAllocation::class);
    }

    /**
     * Active faculty for pickers: "Asha Patel (CS)".
     *
     * @return array<int, string> faculty id => label
     */
    public static function options(): array
    {
        return static::query()
            ->with(['user:id,name', 'department:id,code'])
            ->where('status', EmploymentStatus::Active)
            ->whereHas('user', fn ($q) => $q->whereIn('status', [UserStatus::Active, UserStatus::Invited]))
            ->get()
            ->sortBy(fn (self $f): string => $f->user->name)
            ->mapWithKeys(fn (self $f): array => [$f->id => $f->user->name.' ('.$f->department->code.')'])
            ->all();
    }

    /**
     * Department this faculty heads (if HOD).
     *
     * @return HasOne<Department, $this>
     */
    public function headedDepartment(): HasOne
    {
        return $this->hasOne(Department::class, 'hod_faculty_id');
    }
}
