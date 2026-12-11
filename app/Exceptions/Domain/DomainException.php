<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use RuntimeException;

/**
 * Base for business-rule violations (roadmap 3.3). The message is safe to show
 * to the user; bootstrap/app.php turns it into a 422/409 or a flash toast.
 */
abstract class DomainException extends RuntimeException
{
    public function status(): int
    {
        return 422;
    }
}
