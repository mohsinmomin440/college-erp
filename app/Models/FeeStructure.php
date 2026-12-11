<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\StudentCategory;
use App\Enums\StudentStatus;
use App\Models\Concerns\HasAuditTrail;
use App\Support\Money;
use Database\Factories\FeeStructureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a group of students pays in a year: (year, course, semester?, category?)
 * with items per head, an installment template and its late-fine policy.
 *
 * @property int $id
 * @property int $academic_year_id
 * @property int $course_id
 * @property int|null $semester_id
 * @property StudentCategory|null $category
 * @property string $name
 * @property Money $fine_per_day_paise
 * @property int $grace_days
 * @property Money $max_fine_paise
 * @property bool $is_active
 * @property-read AcademicYear $academicYear
 * @property-read Course $course
 * @property-read Semester|null $semester
 * @property-read Collection<int, FeeStructureItem> $items
 * @property-read Collection<int, FeeInstallmentTemplate> $installments
 * @property-read Collection<int, StudentFee> $invoices
 */
#[Fillable(['academic_year_id', 'course_id', 'semester_id', 'category', 'name', 'fine_per_day_paise', 'grace_days', 'max_fine_paise', 'is_active'])]
class FeeStructure extends Model
{
    /** @use HasFactory<FeeStructureFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'category' => StudentCategory::class,
            'fine_per_day_paise' => MoneyCast::class,
            'max_fine_paise' => MoneyCast::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return HasMany<FeeStructureItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(FeeStructureItem::class);
    }

    /** @return HasMany<FeeInstallmentTemplate, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(FeeInstallmentTemplate::class)->orderBy('sequence');
    }

    /** @return HasMany<StudentFee, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(StudentFee::class);
    }

    public function total(): Money
    {
        return $this->items->reduce(fn (Money $sum, FeeStructureItem $item): Money => $sum->add($item->amount_paise), Money::zero());
    }

    /**
     * Students this structure applies to: course, semester (if set), category (if set), active or detained.
     *
     * @return Builder<Student>
     */
    public function studentsQuery(): Builder
    {
        return Student::query()
            ->where('course_id', $this->course_id)
            ->whereIn('status', [StudentStatus::Active, StudentStatus::Detained])
            ->when($this->semester_id !== null, fn (Builder $q) => $q->where('current_semester_id', $this->semester_id))
            ->when($this->category !== null, fn (Builder $q) => $q->where('category', $this->category));
    }

    public function label(): string
    {
        // needs course and semester loaded
        return $this->course->code.($this->semester !== null ? ' Sem '.$this->semester->number : ' (all semesters)')
            .' · '.($this->category !== null ? $this->category->label() : 'All categories');
    }
}
