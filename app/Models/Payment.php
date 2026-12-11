<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptType;
use App\Models\Concerns\HasAuditTrail;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Money received against an invoice: at the counter (captured at once) or
 * online (initiated → captured / failed via the gateway).
 *
 * @property int $id
 * @property int $student_fee_id
 * @property int $student_id
 * @property PaymentMode $mode
 * @property Money $amount_paise
 * @property Money $refunded_paise
 * @property PaymentStatus $status
 * @property string $reference_no idempotency key of the attempt
 * @property string|null $instrument_no
 * @property string|null $razorpay_order_id
 * @property string|null $razorpay_payment_id
 * @property string|null $razorpay_signature
 * @property int|null $collected_by
 * @property int|null $initiated_by
 * @property Carbon|null $paid_at
 * @property string|null $remarks
 * @property Carbon $created_at
 * @property-read StudentFee $invoice
 * @property-read Student $student
 * @property-read User|null $collector
 * @property-read Receipt|null $receipt
 * @property-read Collection<int, PaymentAllocation> $allocations
 * @property-read Collection<int, Refund> $refunds
 */
#[Fillable(['student_fee_id', 'student_id', 'mode', 'amount_paise', 'status', 'reference_no', 'instrument_no',
    'razorpay_order_id', 'collected_by', 'initiated_by', 'paid_at', 'remarks'])]
class Payment extends Model
{
    use HasAuditTrail;

    /** @var array<string, mixed> DB defaults, so new models match the table */
    protected $attributes = ['refunded_paise' => 0];

    protected function casts(): array
    {
        return [
            'mode' => PaymentMode::class,
            'amount_paise' => MoneyCast::class,
            'refunded_paise' => MoneyCast::class,
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StudentFee, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StudentFee::class, 'student_fee_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    /** @return HasOne<Receipt, $this> the payment receipt (not credit notes) */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class)->where('type', ReceiptType::Payment);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function refundable(): Money
    {
        return $this->amount_paise->subtract($this->refunded_paise)->max(Money::zero());
    }
}
