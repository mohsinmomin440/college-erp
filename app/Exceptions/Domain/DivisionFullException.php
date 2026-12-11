<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** Module 5: a division's capacity cannot be exceeded. */
final class DivisionFullException extends DomainException
{
    public function status(): int
    {
        return 409;
    }
}
