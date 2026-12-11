<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** Deleting a record that other records still use (Module 3: "in use by N records"). */
final class EntityInUseException extends DomainException
{
    public function status(): int
    {
        return 409;
    }
}
