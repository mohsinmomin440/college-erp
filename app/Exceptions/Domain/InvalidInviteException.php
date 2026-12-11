<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class InvalidInviteException extends DomainException
{
    public function __construct(string $message = 'This invitation link is invalid, expired or already used.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 410;
    }
}
