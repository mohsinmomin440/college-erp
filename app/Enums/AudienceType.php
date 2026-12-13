<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** notices.audience_type (Module 12). */
enum AudienceType: string
{
    use HasOptions;

    case All = 'all';
    case Role = 'role';
    case Department = 'department';
    case Course = 'course';
    case Division = 'division';

    public function label(): string
    {
        return match ($this) {
            self::All => __('All users'),
            self::Role => __('Role'),
            self::Department => __('Department'),
            self::Course => __('Course'),
            self::Division => __('Division'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::All => 'indigo',
            self::Role => 'amber',
            self::Department => 'emerald',
            self::Course => 'sky',
            self::Division => 'slate',
        };
    }
}
