<?php

declare(strict_types=1);

namespace App\Services\Fees;

use App\Enums\ApprovalStatus;
use App\Enums\ConcessionType;
use App\Enums\FeeStatus;
use App\Exceptions\Domain\FeeException;
use App\Models\Concession;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Dashboard\DashboardCache;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Concessions (Module 9): Accounts or an Admin requests one (fixed amount or
 * percentage of the invoice's gross), an Admin approves or rejects with
 * remarks. On approval it is applied to the student's open invoice of that
 * year; with no invoice yet it waits and is applied when the invoice is generated.
 */
final class ConcessionService
{
    public function __construct(private readonly FeeLedgerService $ledger) {}

    /**
     * @throws FeeException
     */
    public function request(Student $student, int $yearId, ConcessionType $type, ?Money $amount, ?int $percentBp, string $reason, User $actor, ?StudentFee $invoice = null): Concession
    {
        if (($amount === null) === ($percentBp === null)) {
            throw new FeeException('Give either an amount or a percentage.');
        }

        if (($amount !== null && ! $amount->isPositive()) || ($percentBp !== null && ($percentBp <= 0 || $percentBp > 10000))) {
            throw new FeeException('The concession must be above zero and at most 100%.');
        }

        if ($invoice !== null && ($invoice->student_id !== $student->id || $invoice->academic_year_id !== $yearId)) {
            throw new FeeException('That invoice is not this student\'s for the chosen year.');
        }

        if (mb_strlen(trim($reason)) < 5) {
            throw new FeeException('Give a reason (at least 5 characters).');
        }

        $concession = Concession::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $yearId,
            'student_fee_id' => $invoice?->id,
            'type' => $type,
            'amount_paise' => $amount,
            'percent_bp' => $percentBp,
            'reason' => trim($reason),
            'status' => ApprovalStatus::Requested,
            'requested_by' => $actor->id,
        ]);

        DashboardCache::invalidate('admin', 'accountant');

        return $concession;
    }

    /**
     * @throws FeeException
     */
    public function decide(Concession $concession, bool $approve, User $actor, ?string $remarks = null): Concession
    {
        if (! $approve && trim((string) $remarks) === '') {
            throw new FeeException('Give a reason when rejecting.');
        }

        return DB::transaction(function () use ($concession, $approve, $actor, $remarks): Concession {
            /** @var Concession $concession */
            $concession = Concession::query()->whereKey($concession->id)->lockForUpdate()->firstOrFail();

            if ($concession->status !== ApprovalStatus::Requested) {
                throw new FeeException('This concession is already '.strtolower($concession->status->label()).'.');
            }

            $concession->forceFill([
                'status' => $approve ? ApprovalStatus::Approved : ApprovalStatus::Rejected,
                'approved_by' => $actor->id,
                'decided_at' => now(),
                'decision_remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            ])->save();

            if ($approve) {
                $invoiceId = $concession->student_fee_id ?? StudentFee::query()->where('student_id', $concession->student_id)
                    ->where('academic_year_id', $concession->academic_year_id)->where('status', '!=', FeeStatus::Cancelled)
                    ->orderBy('id')->value('id');

                if ($invoiceId !== null) {
                    $fee = $this->ledger->lock($invoiceId);
                    $this->ledger->recalculateFines($fee);
                    $this->ledger->applyConcession($fee, $concession);
                }
            }

            DashboardCache::invalidate('admin', 'accountant');

            return $concession;
        });
    }
}
