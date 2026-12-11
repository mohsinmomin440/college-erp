<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\FeeStatus;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_fee_id
 * @property int $sequence
 * @property Carbon $due_date
 * @property Money $amount_paise
 * @property Money $paid_paise
 * @property Money $fine_paise fine charged so far (recomputed, never incremented)
 * @property Money $fine_paid_paise
 * @property Carbon|null $fine_waived_at
 * @property int|null $fine_waived_by
 * @property string|null $fine_waive_reason
 * @property FeeStatus $status
 * @property-read StudentFee $invoice
 */
#[Fillable(['student_fee_id', 'sequence', 'due_date', 'amount_paise', 'paid_paise', 'fine_paise', 'fine_paid_paise', 'status'])]
class FeeInstallment extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['paid_paise' => 0, 'fine_paise' => 0, 'fine_paid_paise' => 0];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'amount_paise' => MoneyCast::class,
            'paid_paise' => MoneyCast::class,
            'fine_paise' => MoneyCast::class,
            'fine_paid_paise' => MoneyCast::class,
            'fine_waived_at' => 'datetime',
            'status' => FeeStatus::class,
        ];
    }

    /** @return BelongsTo<StudentFee, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StudentFee::class, 'student_fee_id');
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function principalDue(): Money
    {
        return $this->amount_paise->subtract($this->paid_paise)->max(Money::zero());
    }

    public function fineDue(): Money
    {
        return $this->fine_paise->subtract($this->fine_paid_paise)->max(Money::zero());
    }

    public function outstanding(): Money
    {
        return $this->principalDue()->add($this->fineDue());
    }

    /** Due today is not overdue (roadmap edge case). */
    public function isOverdue(?Carbon $today = null): bool
    {
        return $this->principalDue()->isPositive() && $this->due_date->lt(($today ?? today())->copy()->startOfDay());
    }
}
