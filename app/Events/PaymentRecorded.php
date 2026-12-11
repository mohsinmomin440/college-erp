<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Payment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Roadmap 9.1: a payment was captured and allocated (after commit). Listener: SendPaymentReceipt. */
final class PaymentRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Payment $payment) {}
}
