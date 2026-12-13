<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** attendance_records.status (roadmap Appendix A). */
enum AttendanceStatus: string
{
    use HasOptions;

    case Present = 'present';
    case Absent = 'absent';
    case Late = 'late';
    case Leave = 'leave';

    public function label(): string
    {
        return match ($this) {
            self::Present => __('Present'),
            self::Absent => __('Absent'),
            self::Late => __('Late'),
            self::Leave => __('Leave'),
        };
    }

    /** One-letter code for the marking grid and reports. */
    public function short(): string
    {
        return strtoupper($this->value[0]);
    }

    public function color(): string
    {
        return match ($this) {
            self::Present => 'emerald',
            self::Absent => 'rose',
            self::Late => 'amber',
            self::Leave => 'sky',
        };
    }
}
