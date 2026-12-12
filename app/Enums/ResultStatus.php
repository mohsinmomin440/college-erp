<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** results.result_status (roadmap Appendix A). */
enum ResultStatus: string
{
    use HasOptions;

    case Pass = 'pass';
    case Fail = 'fail';
    case Atkt = 'atkt';
    case Absent = 'absent';
    case Withheld = 'withheld';

    public function label(): string
    {
        return match ($this) {
            self::Pass => 'Pass',
            self::Fail => 'Fail',
            self::Atkt => 'ATKT',
            self::Absent => 'Absent',
            self::Withheld => 'Withheld',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pass => 'emerald',
            self::Fail => 'rose',
            self::Atkt => 'amber',
            self::Absent => 'slate',
            self::Withheld => 'slate',
        };
    }
}
