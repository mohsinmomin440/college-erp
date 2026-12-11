<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class SystemRoleException extends DomainException
{
    public function __construct(string $message = 'System roles cannot be renamed or deleted.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 409;
    }
}
