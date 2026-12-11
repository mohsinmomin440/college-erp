<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Fees\OnlinePaymentService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Every 5 minutes (roadmap 9.3): close abandoned online orders after checking with the gateway. */
final class ExpireOnlinePaymentsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(OnlinePaymentService $online): void
    {
        $online->expireAbandoned();
    }
}
