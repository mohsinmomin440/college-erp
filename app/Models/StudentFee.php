<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\FeeStatus;
use App\Models\Concerns\HasAuditTrail;
use App\Support\Money;
use Database\Factories\StudentFeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A student's fee invoice for one structure in one academic year (roadmap 6.6).
 * gross − concession = net; paid_paise counts principal only (fines live on installments).
 *
 * @property int $id
 * @property int $student_id
 * @property int $academic_year_id
 * @property int $fee_structure_id
 * @property string $invoice_no
 * @property Money $gross_paise
 * @property Money $concession_paise
 * @property Money $net_paise
 * @property Money $paid_paise
 * @property FeeStatus $status
 * @property Carbon $created_at
 * @property-read Student $student
 * @property-read AcademicYear $academicYear
 * @property-read FeeStructure $structure
 * @property-read Collection<int, StudentFeeItem> $items
 * @property-read Collection<int, FeeInstallment> $installments
 * @property-read Collection<int, Payment> $payments
 */
#[Fillable(['student_id', 'academic_year_id', 'fee_structure_id', 'invoice_no', 'gross_paise', 'concession_paise', 'net_paise', 'paid_paise', 'status'])]
class StudentFee extends Model
{
    /** @use HasFactory<StudentFeeFactory> */
    use HasAuditTrail, HasFactory;

    protected function casts(): array
    {
        return [
            'gross_paise' => MoneyCast::class,
            'concession_paise' => MoneyCast::class,
            'net_paise' => MoneyCast::class,
            'paid_paise' => MoneyCast::class,
            'status' => FeeStatus::class,
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<FeeStructure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }

    /** @return HasMany<StudentFeeItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StudentFeeItem::class);
    }

    /** @return HasMany<FeeInstallment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(FeeInstallment::class)->orderBy('sequence');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Principal + fine still to pay (needs installments loaded). */
    public function outstanding(): Money
    {
        return $this->installments->reduce(fn (Money $sum, FeeInstallment $i): Money => $sum->add($i->outstanding()), Money::zero());
    }

    public function fineDue(): Money
    {
        return $this->installments->reduce(fn (Money $sum, FeeInstallment $i): Money => $sum->add($i->fineDue()), Money::zero());
    }
}
