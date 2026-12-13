<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** payments.status (roadmap Appendix A). Refunded = fully refunded. */
enum PaymentStatus: string
{
    use HasOptions;

    case Initiated = 'initiated';
    case Captured = 'captured';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Initiated => __('Initiated'),
            self::Captured => __('Captured'),
            self::Failed => __('Failed'),
            self::Refunded => __('Refunded'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Initiated => 'amber',
            self::Captured => 'emerald',
            self::Failed => 'rose',
            self::Refunded => 'slate',
        };
    }
}
