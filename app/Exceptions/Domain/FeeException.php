<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** A fee or payment action the rules do not allow (overpayment, nothing due, already decided…). */
final class FeeException extends DomainException
{
    public function status(): int
    {
        return 422;
    }
}
