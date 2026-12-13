<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum GuardianRelation: string
{
    use HasOptions;

    case Father = 'father';
    case Mother = 'mother';
    case Guardian = 'guardian';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Father => __('Father'),
            self::Mother => __('Mother'),
            self::Guardian => __('Guardian'),
            self::Other => __('Other'),
        };
    }
}
