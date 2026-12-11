<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** An attendance action that the rules do not allow (future date, holiday, locked, not on the roll…). */
final class AttendanceException extends DomainException
{
    public function status(): int
    {
        return 422;
    }
}
