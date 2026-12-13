<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Reservation category (roadmap 6.3). */
enum StudentCategory: string
{
    use HasOptions;

    case General = 'general';
    case Obc = 'obc';
    case Sc = 'sc';
    case St = 'st';
    case Ews = 'ews';

    public function label(): string
    {
        return match ($this) {
            self::General => __('General'),
            self::Obc => __('OBC'),
            self::Sc => __('SC'),
            self::St => __('ST'),
            self::Ews => __('EWS'),
        };
    }
}
