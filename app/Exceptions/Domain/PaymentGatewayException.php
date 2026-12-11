<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** The payment gateway is not configured or did not answer. */
final class PaymentGatewayException extends DomainException
{
    public function status(): int
    {
        return 502;
    }
}
