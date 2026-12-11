<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\FeeStatus;
use App\Models\StudentFee;
use App\Services\Fees\FeeLedgerService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Daily (roadmap 9.3): late fines for every open invoice, then statuses
 * (pending → overdue). Overwrites, never increments, so reruns are safe.
 */
final class RecalculateFinesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(FeeLedgerService $ledger): void
    {
        StudentFee::query()->whereIn('status', [FeeStatus::Pending, FeeStatus::Partial, FeeStatus::Overdue])
            ->select('id')->chunkById(200, function ($invoices) use ($ledger): void {
                foreach ($invoices as $invoice) {
                    DB::transaction(function () use ($ledger, $invoice): void {
                        $fee = $ledger->lock($invoice->id);
                        $ledger->recalculateFines($fee);
                        $ledger->refresh($fee);
                    });
                }
            });
    }
}
