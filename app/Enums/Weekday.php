<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Carbon\CarbonInterface;

/** timetable_entries.day_of_week: 1 = Monday … 6 = Saturday (ISO numbering, no Sunday). */
enum Weekday: int
{
    use HasOptions;

    case Monday = 1;
    case Tuesday = 2;
    case Wednesday = 3;
    case Thursday = 4;
    case Friday = 5;
    case Saturday = 6;

    public function label(): string
    {
        return $this->name;
    }

    public function short(): string
    {
        return substr($this->name, 0, 3);
    }

    /** null on Sunday. */
    public static function fromDate(CarbonInterface $date): ?self
    {
        return self::tryFrom($date->isoWeekday());
    }
}
