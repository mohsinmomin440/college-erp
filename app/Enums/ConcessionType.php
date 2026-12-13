<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** concessions.type (roadmap 6.6). */
enum ConcessionType: string
{
    use HasOptions;

    case Scholarship = 'scholarship';
    case Waiver = 'waiver';
    case Sibling = 'sibling';

    public function label(): string
    {
        return match ($this) {
            self::Scholarship => __('Scholarship'),
            self::Waiver => __('Waiver'),
            self::Sibling => __('Sibling'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scholarship => 'indigo',
            self::Waiver => 'sky',
            self::Sibling => 'emerald',
        };
    }
}
