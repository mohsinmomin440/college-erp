<?php

declare(strict_types=1);

namespace App\Actions\Fees;

use App\Enums\ApprovalStatus;
use App\Enums\FeeStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Events\PaymentRecorded;
use App\Exceptions\Domain\FeeException;
use App\Models\FeeInstallment;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Fees\FeeLedgerService;
use App\Services\Fees\FeeMath;
use App\Services\Fees\ReceiptService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Module 9 RecordPaymentAction, in one transaction:
 * lock the invoice → recompute fines → allocate oldest installment first
 * (fine, then principal) → statuses → payment + receipt → PaymentRecorded.
 * Counter payments are rejected above the outstanding amount; the form's
 * idempotency key (reference_no) makes a retried request return the first payment.
 */
final class RecordPaymentAction
{
    public function __construct(
        private readonly FeeLedgerService $ledger,
        private readonly ReceiptService $receipts,
    ) {}

    /**
     * @throws FeeException
     */
    public function counter(StudentFee $fee, Money $amount, PaymentMode $mode, ?string $instrument, string $reference, User $actor, ?string $remarks = null): Payment
    {
        if ($mode === PaymentMode::Online) {
            throw new FeeException('Online payments come through the payment gateway.');
        }

        if ($mode->needsInstrument() && trim((string) $instrument) === '') {
            throw new FeeException('Enter the '.$mode->label().' number / reference.');
        }

        return DB::transaction(function () use ($fee, $amount, $mode, $instrument, $reference, $actor, $remarks): Payment {
            $fee = $this->ledger->lock($fee);
            $retry = Payment::query()->where('reference_no', $reference)->first();

            if ($retry !== null) {
                if ($retry->student_fee_id !== $fee->id) {
                    throw new FeeException('This form was already used for another invoice. Reload the page.');
                }

                return $retry; // the same request sent twice: one payment
            }

            $this->assertOpen($fee);
            $this->ledger->recalculateFines($fee);
            $this->assertWithinOutstanding($fee, $amount);

            $payment = Payment::query()->create([
                'student_fee_id' => $fee->id,
                'student_id' => $fee->student_id,
                'mode' => $mode,
                'amount_paise' => $amount,
                'status' => PaymentStatus::Captured,
                'reference_no' => $reference,
                'instrument_no' => $instrument !== null && trim($instrument) !== '' ? trim($instrument) : null,
                'collected_by' => $actor->id,
                'paid_at' => now(),
                'remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            ]);

            $this->settle($fee, $payment, $amount);

            return $payment;
        });
    }

    /**
     * Allocate a captured payment on a locked invoice (with fines up to date),
     * issue the receipt and fire PaymentRecorded. Online money that exceeds
     * what is still due (paid at the counter meanwhile) is left unallocated
     * and a refund request for it is raised for an Admin.
     */
    public function settle(StudentFee $fee, Payment $payment, Money $amount): void
    {
        $allocatable = $amount->min($fee->outstanding());

        if ($allocatable->isPositive()) {
            $dues = $fee->installments->sortBy([['due_date', 'asc'], ['sequence', 'asc']])
                ->map(fn (FeeInstallment $i): array => ['id' => $i->id, 'principal' => $i->principalDue()->paise, 'fine' => $i->fineDue()->paise])
                ->values()->all();

            foreach (FeeMath::allocate($dues, $allocatable->paise) as $share) {
                /** @var FeeInstallment $installment */
                $installment = $fee->installments->firstWhere('id', $share['id']);
                $installment->paid_paise = $installment->paid_paise->add(Money::ofPaise($share['principal']));
                $installment->fine_paid_paise = $installment->fine_paid_paise->add(Money::ofPaise($share['fine']));
                $installment->save();

                PaymentAllocation::query()->create([
                    'payment_id' => $payment->id, 'fee_installment_id' => $installment->id,
                    'amount_paise' => $share['principal'], 'fine_paise' => $share['fine'],
                ]);
            }
        }

        $excess = $amount->subtract($allocatable);

        if ($excess->isPositive()) {
            Refund::query()->create([
                'payment_id' => $payment->id, 'amount_paise' => $excess, 'status' => ApprovalStatus::Requested,
                'reason' => 'Paid '.$excess->format().' more than was due (the dues were paid meanwhile). Refund the excess.',
            ]);
            Log::channel('payments')->warning('Payment exceeded the outstanding amount', ['payment' => $payment->id, 'excess_paise' => $excess->paise]);
        }

        $this->ledger->refresh($fee);
        $this->receipts->issue($payment);
        PaymentRecorded::dispatch($payment);
    }

    /** @throws FeeException */
    public function assertOpen(StudentFee $fee): void
    {
        if ($fee->status === FeeStatus::Cancelled) {
            throw new FeeException('This invoice is cancelled.');
        }
    }

    /** @throws FeeException */
    public function assertWithinOutstanding(StudentFee $fee, Money $amount): void
    {
        $outstanding = $fee->outstanding();

        if (! $amount->isPositive()) {
            throw new FeeException('The amount must be more than zero.');
        }

        if ($amount->greaterThan($outstanding)) {
            throw new FeeException($outstanding->isZero()
                ? 'Nothing is due on this invoice.'
                : 'The amount is more than the outstanding '.$outstanding->format().'. The most you can take is '.$outstanding->format().'.');
        }
    }
}
