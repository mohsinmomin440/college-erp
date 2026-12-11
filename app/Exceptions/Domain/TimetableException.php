<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** A timetable entry that is invalid in itself (break period, wrong allocation, dates outside the year). */
final class TimetableException extends DomainException
{
    public function status(): int
    {
        return 422;
    }
}
