<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class LastSuperAdminException extends DomainException
{
    public function __construct(string $message = 'At least one active Super Admin must remain.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 409;
    }
}
