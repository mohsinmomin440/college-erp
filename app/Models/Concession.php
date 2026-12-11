<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ApprovalStatus;
use App\Enums\ConcessionType;
use App\Models\Concerns\HasAuditTrail;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A fee concession: a fixed amount or a percentage of the invoice's gross,
 * requested by Accounts and approved by an Admin (roadmap 6.6, Module 9).
 *
 * @property int $id
 * @property int $student_id
 * @property int $academic_year_id
 * @property int|null $student_fee_id invoice it was applied to
 * @property ConcessionType $type
 * @property Money|null $amount_paise
 * @property int|null $percent_bp
 * @property Money $applied_paise
 * @property string $reason
 * @property ApprovalStatus $status
 * @property int|null $requested_by
 * @property int|null $approved_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_remarks
 * @property Carbon $created_at
 * @property-read Student $student
 * @property-read StudentFee|null $invoice
 * @property-read User|null $requester
 * @property-read User|null $approver
 */
#[Fillable(['student_id', 'academic_year_id', 'student_fee_id', 'type', 'amount_paise', 'percent_bp', 'reason', 'status', 'requested_by'])]
class Concession extends Model
{
    use HasAuditTrail;

    /** @var array<string, mixed> */
    protected $attributes = ['applied_paise' => 0];

    protected function casts(): array
    {
        return [
            'type' => ConcessionType::class,
            'amount_paise' => MoneyCast::class,
            'applied_paise' => MoneyCast::class,
            'status' => ApprovalStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<StudentFee, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StudentFee::class, 'student_fee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** "₹5,000.00" or "10.00%". */
    public function describe(): string
    {
        return $this->amount_paise !== null
            ? $this->amount_paise->format()
            : number_format(($this->percent_bp ?? 0) / 100, 2).'%';
    }

    /** Value against an invoice's gross. */
    public function valueFor(Money $gross): Money
    {
        return $this->amount_paise ?? $gross->percentage($this->percent_bp ?? 0);
    }
}
