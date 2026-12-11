<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ReceiptType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A numbered receipt (REC/2026-27/000001) or credit note (CN/…) — the PDF is
 * rendered from these rows on demand, so it always matches the books.
 *
 * @property int $id
 * @property string $receipt_no
 * @property ReceiptType $type
 * @property int $payment_id
 * @property int|null $refund_id
 * @property Money $amount_paise
 * @property Carbon $issued_at
 * @property-read Payment $payment
 * @property-read Refund|null $refund
 */
#[Fillable(['receipt_no', 'type', 'payment_id', 'refund_id', 'amount_paise', 'issued_at'])]
class Receipt extends Model
{
    protected function casts(): array
    {
        return ['type' => ReceiptType::class, 'amount_paise' => MoneyCast::class, 'issued_at' => 'datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Refund, $this> */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }
}
