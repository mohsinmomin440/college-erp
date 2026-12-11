<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** Module 6: a faculty, room, division or batch is already booked in that slot. */
final class SlotConflictException extends DomainException
{
    public function status(): int
    {
        return 409;
    }
}
