<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** student_fees.status and fee_installments.status (roadmap Appendix A). */
enum FeeStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Partial = 'partial';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Partial => __('Partial'),
            self::Paid => __('Paid'),
            self::Overdue => __('Overdue'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Partial => 'sky',
            self::Paid => 'emerald',
            self::Overdue => 'rose',
            self::Cancelled => 'slate',
        };
    }
}
