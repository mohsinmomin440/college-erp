<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of a payment went to an installment's principal and fine.
 * A refund adds negative rows (refund_id set) instead of editing these.
 *
 * @property int $id
 * @property int $payment_id
 * @property int $fee_installment_id
 * @property Money $amount_paise
 * @property Money $fine_paise
 * @property int|null $refund_id
 * @property-read FeeInstallment $installment
 * @property-read Payment $payment
 */
#[Fillable(['payment_id', 'fee_installment_id', 'amount_paise', 'fine_paise', 'refund_id'])]
class PaymentAllocation extends Model
{
    protected function casts(): array
    {
        return ['amount_paise' => MoneyCast::class, 'fine_paise' => MoneyCast::class];
    }

    /** @return BelongsTo<FeeInstallment, $this> */
    public function installment(): BelongsTo
    {
        return $this->belongsTo(FeeInstallment::class, 'fee_installment_id');
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
