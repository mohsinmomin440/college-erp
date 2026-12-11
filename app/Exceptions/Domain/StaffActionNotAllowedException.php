<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class StaffActionNotAllowedException extends DomainException
{
    public function __construct(string $message = 'This action is not allowed for this staff member.')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 409;
    }
}
