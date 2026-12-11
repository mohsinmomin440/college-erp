<?php

declare(strict_types=1);

namespace App\Enums;

/** attendance_sessions.status: open (faculty may edit) → locked (override only). */
enum SessionStatus: string
{
    case Open = 'open';
    case Locked = 'locked';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return $this === self::Open ? 'emerald' : 'slate';
    }
}
