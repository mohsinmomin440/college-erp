<?php

declare(strict_types=1);

namespace App\Enums;

/** faculties.status — mirrors the account status for employment records. */
enum EmploymentStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Inactive => __('Inactive'),
        };
    }

    public function color(): string
    {
        return $this === self::Active ? 'emerald' : 'slate';
    }
}
