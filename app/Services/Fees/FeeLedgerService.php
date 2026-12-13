<?php

declare(strict_types=1);

namespace App\Services\Fees;

use App\Enums\FeeStatus;
use App\Exceptions\Domain\FeeException;
use App\Models\Concession;
use App\Models\FeeInstallment;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Dashboard\DashboardCache;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Keeps an invoice's numbers right: late fines (recomputed, never
 * incremented), installment and invoice statuses, and concessions.
 * Callers pass an invoice they have locked (lockForUpdate) inside a transaction.
 */
final class FeeLedgerService
{
    /** Recalculate today's fines and refresh status for all open invoices of a student. */
    public function refreshStudentInvoices(Student $student): void
    {
        $ids = StudentFee::query()
            ->where('student_id', $student->id)
            ->whereIn('status', [FeeStatus::Pending, FeeStatus::Partial, FeeStatus::Overdue])
            ->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $fee = $this->lock($id);
                $this->recalculateFines($fee);
                $this->refresh($fee);
            });
        }
    }

    /** Lock an invoice row and load what the ledger needs. Call inside a transaction. */
    public function lock(StudentFee|int $fee): StudentFee
    {
        /** @var StudentFee $locked */
        $locked = StudentFee::query()->with(['structure', 'installments'])->whereKey($fee instanceof StudentFee ? $fee->getKey() : $fee)->lockForUpdate()->firstOrFail();

        return $locked;
    }

    /**
     * fine = min(max, max(0, days overdue − grace) × per day) for installments
     * with principal still due; paid and waived installments keep their fine.
     * Never below what was already paid. Safe to run any number of times.
     */
    public function recalculateFines(StudentFee $fee, ?Carbon $today = null): void
    {
        if ($fee->status === FeeStatus::Cancelled) {
            return;
        }

        $today ??= today();
        $policy = $fee->structure;

        foreach ($fee->installments as $installment) {
            if ($installment->fine_waived_at !== null || $installment->principalDue()->isZero()) {
                continue;
            }

            $fine = FeeMath::fine($policy->fine_per_day_paise->paise, $policy->grace_days, $policy->max_fine_paise->paise, $installment->due_date, $today);
            $fine = max($fine, $installment->fine_paid_paise->paise);

            if ($fine !== $installment->fine_paise->paise) {
                $installment->fine_paise = Money::ofPaise($fine);
                $installment->save();
            }
        }
    }

    /** Installment and invoice statuses plus the invoice's paid total. */
    public function refresh(StudentFee $fee, ?Carbon $today = null): void
    {
        $today ??= today();
        $changed = false;

        foreach ($fee->installments as $installment) {
            $status = match (true) {
                $installment->outstanding()->isZero() => FeeStatus::Paid,
                $installment->isOverdue($today) => FeeStatus::Overdue,
                $installment->paid_paise->isPositive() || $installment->fine_paid_paise->isPositive() => FeeStatus::Partial,
                default => FeeStatus::Pending,
            };

            if ($installment->status !== $status) {
                $installment->status = $status;
                $installment->save();
                $changed = true;
            }
        }

        if ($fee->status === FeeStatus::Cancelled) {
            if ($changed) {
                DashboardCache::invalidate('admin', 'accountant');
            }

            return;
        }

        $statuses = $fee->installments->map(fn (FeeInstallment $i): FeeStatus => $i->status);
        $fee->paid_paise = $fee->installments->reduce(fn (Money $sum, FeeInstallment $i): Money => $sum->add($i->paid_paise), Money::zero());
        $fee->status = match (true) {
            $statuses->every(fn (FeeStatus $s): bool => $s === FeeStatus::Paid) => FeeStatus::Paid,
            $statuses->contains(FeeStatus::Overdue) => FeeStatus::Overdue,
            $fee->paid_paise->isPositive() => FeeStatus::Partial,
            default => FeeStatus::Pending,
        };

        if ($fee->isDirty()) {
            $fee->save();
            $changed = true;
        }

        // Only a real change to statuses or totals makes the cached dashboards stale.
        if ($changed) {
            DashboardCache::invalidate('admin', 'accountant');
        }
    }

    /**
     * Apply an approved concession to a locked invoice: capped at the principal
     * still due, spread over the unpaid installments in proportion to what
     * each still owes (Module 9). Already-paid money is not returned here.
     */
    public function applyConcession(StudentFee $fee, Concession $concession): Money
    {
        $dues = $fee->installments->mapWithKeys(fn (FeeInstallment $i): array => [$i->id => $i->principalDue()->paise])->filter()->all();
        $applied = min($concession->valueFor($fee->gross_paise)->paise, array_sum($dues));

        if ($applied > 0) {
            $shares = FeeMath::split($applied, $dues);

            foreach ($fee->installments as $installment) {
                if (($shares[$installment->id] ?? 0) > 0) {
                    $installment->amount_paise = $installment->amount_paise->subtract(Money::ofPaise($shares[$installment->id]));
                    $installment->save();
                }
            }

            $fee->concession_paise = $fee->concession_paise->add(Money::ofPaise($applied));
            $fee->net_paise = $fee->net_paise->subtract(Money::ofPaise($applied));
        }

        $concession->forceFill(['student_fee_id' => $fee->id, 'applied_paise' => $applied])->save();
        $this->refresh($fee);

        return Money::ofPaise($applied);
    }

    /**
     * Admin waives the remaining fine of an installment (reason + audit). The
     * fine stops accruing for it.
     *
     * @throws FeeException
     */
    public function waiveFine(FeeInstallment $installment, string $reason, User $actor): FeeInstallment
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new FeeException('Give a reason (at least 5 characters) for waiving the fine.');
        }

        return DB::transaction(function () use ($installment, $reason, $actor): FeeInstallment {
            $fee = $this->lock($installment->student_fee_id);
            $this->recalculateFines($fee);
            /** @var FeeInstallment $target */
            $target = $fee->installments->firstWhere('id', $installment->id);

            if ($target->fineDue()->isZero()) {
                throw new FeeException('There is no fine to waive on this installment.');
            }

            $waived = $target->fineDue();
            $target->forceFill([
                'fine_paise' => $target->fine_paid_paise,
                'fine_waived_at' => now(),
                'fine_waived_by' => $actor->id,
                'fine_waive_reason' => trim($reason),
            ])->save();
            $this->refresh($fee);

            activity('audit')->performedOn($fee)->causedBy($actor)
                ->withProperties(['installment' => $target->sequence, 'waived_paise' => $waived->paise, 'reason' => trim($reason)])
                ->event('fine_waived')->log('Fine waived');

            return $target;
        });
    }
}
