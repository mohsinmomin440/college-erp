<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A head line copied onto an invoice; later structure edits do not change it.
 *
 * @property int $id
 * @property int $student_fee_id
 * @property int $fee_head_id
 * @property Money $amount_paise
 * @property-read FeeHead $head
 */
#[Fillable(['student_fee_id', 'fee_head_id', 'amount_paise'])]
class StudentFeeItem extends Model
{
    protected function casts(): array
    {
        return ['amount_paise' => MoneyCast::class];
    }

    /** @return BelongsTo<FeeHead, $this> */
    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }
}
