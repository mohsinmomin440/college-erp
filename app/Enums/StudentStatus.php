<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** students.status (Appendix A). */
enum StudentStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Detained = 'detained';
    case PassedOut = 'passed_out';
    case Dropped = 'dropped';
    case TcIssued = 'tc_issued';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Detained => __('Detained'),
            self::PassedOut => __('Passed out'),
            self::Dropped => __('Dropped'),
            self::TcIssued => __('TC issued'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'emerald',
            self::Detained => 'amber',
            self::PassedOut => 'indigo',
            self::Dropped, self::TcIssued => 'slate',
        };
    }

    /** Takes a seat in a division and can log in. */
    public function isEnrolled(): bool
    {
        return $this === self::Active || $this === self::Detained;
    }
}
