<?php

declare(strict_types=1);

namespace App\Services\Fees;

use App\Enums\ApprovalStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\Domain\FeeException;
use App\Models\FeeInstallment;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\User;
use App\Services\Dashboard\DashboardCache;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Refunds (Module 9): Accounts requests, an Admin approves. Approval first
 * returns any part of the payment that was never allocated (an online
 * overpayment), then reverses allocations — latest installment first,
 * principal before fine — as negative allocation rows, and issues a credit note.
 * The installments become due again.
 */
final class RefundService
{
    public function __construct(
        private readonly FeeLedgerService $ledger,
        private readonly ReceiptService $receipts,
    ) {}

    /**
     * @throws FeeException
     */
    public function request(Payment $payment, Money $amount, string $reason, User $actor): Refund
    {
        if ($payment->status !== PaymentStatus::Captured) {
            throw new FeeException('Only a received payment can be refunded.');
        }

        $pending = Money::ofPaise((int) $payment->refunds()->where('status', ApprovalStatus::Requested)->sum('amount_paise'));
        $available = $payment->refundable()->subtract($pending);

        if (! $amount->isPositive() || $amount->greaterThan($available)) {
            throw new FeeException('You can request at most '.$available->max(Money::zero())->format().' for this payment.');
        }

        if (mb_strlen(trim($reason)) < 5) {
            throw new FeeException('Give a reason (at least 5 characters).');
        }

        $refund = Refund::query()->create([
            'payment_id' => $payment->id, 'amount_paise' => $amount, 'reason' => trim($reason),
            'status' => ApprovalStatus::Requested, 'requested_by' => $actor->id,
        ]);

        DashboardCache::invalidate('admin', 'accountant');

        return $refund;
    }

    /**
     * @throws FeeException
     */
    public function decide(Refund $refund, bool $approve, User $actor, ?string $remarks = null): Refund
    {
        if (! $approve && trim((string) $remarks) === '') {
            throw new FeeException('Give a reason when rejecting.');
        }

        return DB::transaction(function () use ($refund, $approve, $actor, $remarks): Refund {
            $studentFeeId = (int) Payment::query()->whereKey($refund->payment_id)->value('student_fee_id');
            $fee = $this->ledger->lock($studentFeeId);
            /** @var Refund $refund */
            $refund = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            /** @var Payment $payment */
            $payment = Payment::query()->with('allocations')->whereKey($refund->payment_id)->lockForUpdate()->firstOrFail();

            if ($refund->status !== ApprovalStatus::Requested) {
                throw new FeeException('This refund is already '.strtolower($refund->status->label()).'.');
            }

            $refund->forceFill([
                'status' => $approve ? ApprovalStatus::Approved : ApprovalStatus::Rejected,
                'approved_by' => $actor->id,
                'decided_at' => now(),
                'decision_remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            ])->save();

            if (! $approve) {
                DashboardCache::invalidate('admin', 'accountant');

                return $refund;
            }

            if ($refund->amount_paise->greaterThan($payment->refundable())) {
                throw new FeeException('Only '.$payment->refundable()->format().' of this payment can still be refunded.');
            }

            $this->reverse($payment, $fee->installments->keyBy('id')->all(), $refund);

            $payment->refunded_paise = $payment->refunded_paise->add($refund->amount_paise);
            $payment->status = $payment->refundable()->isZero() ? PaymentStatus::Refunded : PaymentStatus::Captured;
            $payment->save();

            $this->ledger->refresh($fee);
            $this->receipts->creditNote($refund);

            return $refund;
        });
    }

    /** @param  array<int, FeeInstallment>  $installments */
    private function reverse(Payment $payment, array $installments, Refund $refund): void
    {
        $net = []; // installment id => [principal, fine] still allocated from this payment

        foreach ($payment->allocations as $row) {
            $net[$row->fee_installment_id] ??= [0, 0];
            $net[$row->fee_installment_id][0] += $row->amount_paise->paise;
            $net[$row->fee_installment_id][1] += $row->fine_paise->paise;
        }

        $allocated = array_sum(array_map(fn (array $n): int => $n[0] + $n[1], $net));
        $unallocated = $payment->amount_paise->paise - $payment->refunded_paise->paise - $allocated;
        $left = $refund->amount_paise->paise - max(0, min($unallocated, $refund->amount_paise->paise));

        uksort($net, fn (int $a, int $b): int => [$installments[$b]->due_date, $installments[$b]->sequence] <=> [$installments[$a]->due_date, $installments[$a]->sequence]);

        foreach ($net as $installmentId => [$principal, $fine]) {
            if ($left <= 0) {
                break;
            }

            $p = min($left, $principal);
            $left -= $p;
            $f = min($left, $fine);
            $left -= $f;

            if ($p + $f === 0) {
                continue;
            }

            $installment = $installments[$installmentId];
            $installment->paid_paise = $installment->paid_paise->subtract(Money::ofPaise($p));
            $installment->fine_paid_paise = $installment->fine_paid_paise->subtract(Money::ofPaise($f));
            $installment->save();

            PaymentAllocation::query()->create([
                'payment_id' => $payment->id, 'fee_installment_id' => $installmentId,
                'amount_paise' => -$p, 'fine_paise' => -$f, 'refund_id' => $refund->id,
            ]);
        }
    }
}
