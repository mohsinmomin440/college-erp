<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** receipts.type: a payment receipt, or a credit note issued for a refund. */
enum ReceiptType: string
{
    use HasOptions;

    case Payment = 'payment';
    case CreditNote = 'credit_note';

    public function label(): string
    {
        return match ($this) {
            self::Payment => __('Receipt'),
            self::CreditNote => __('Credit note'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Payment => 'emerald',
            self::CreditNote => 'rose',
        };
    }
}
