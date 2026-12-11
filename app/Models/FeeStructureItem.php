<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $fee_structure_id
 * @property int $fee_head_id
 * @property Money $amount_paise
 * @property-read FeeHead $head
 */
#[Fillable(['fee_structure_id', 'fee_head_id', 'amount_paise'])]
class FeeStructureItem extends Model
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
