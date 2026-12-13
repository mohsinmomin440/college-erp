<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** payments.mode (roadmap Appendix A). */
enum PaymentMode: string
{
    use HasOptions;

    case Cash = 'cash';
    case Cheque = 'cheque';
    case Dd = 'dd';
    case Upi = 'upi';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Cash => __('Cash'),
            self::Cheque => __('Cheque'),
            self::Dd => __('DD'),
            self::Upi => __('UPI'),
            self::Online => __('Online'),
        };
    }

    /** @return list<self> counter modes (an Accountant records them); Online goes through the gateway. */
    public static function counter(): array
    {
        return [self::Cash, self::Cheque, self::Dd, self::Upi];
    }

    /** Modes that carry an instrument / transaction reference. */
    public function needsInstrument(): bool
    {
        return $this === self::Cheque || $this === self::Dd || $this === self::Upi;
    }

    public function color(): string
    {
        return match ($this) {
            self::Cash => 'emerald',
            self::Cheque => 'sky',
            self::Dd => 'sky',
            self::Upi => 'indigo',
            self::Online => 'indigo',
        };
    }
}
