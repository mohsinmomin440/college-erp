<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class RoleInUseException extends DomainException
{
    public function __construct(string $message = 'This role is still assigned to users.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 409;
    }
}
