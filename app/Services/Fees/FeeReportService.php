<?php

declare(strict_types=1);

namespace App\Services\Fees;

use App\Enums\ApprovalStatus;
use App\Enums\FeeStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptType;
use App\Models\FeeHead;
use App\Models\FeeInstallment;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\StudentFee;
use App\Models\StudentFeeItem;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Fee reports (Module 9): daily collection, defaulters with aging,
 * head-wise collection, installment forecast and reconciliation.
 * Amounts are integer paise.
 */
final class FeeReportService
{
    /**
     * Money received between two dates (by payment date), by mode and by collector.
     *
     * @return array{byMode: list<array{mode: PaymentMode, count: int, paise: int}>, byCollector: list<array{name: string, count: int, paise: int}>,
     *     count: int, paise: int, refunded: int, net: int}
     */
    public function collection(Carbon $from, Carbon $to): array
    {
        $payments = Payment::query()->with('collector:id,name')
            ->whereIn('status', [PaymentStatus::Captured, PaymentStatus::Refunded])
            ->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->get();
        $refunded = (int) Refund::query()->where('status', ApprovalStatus::Approved)
            ->whereBetween('decided_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->sum('amount_paise');

        $byMode = $payments->groupBy(fn (Payment $p): string => $p->mode->value)
            ->map(fn (Collection $g, string $mode): array => ['mode' => PaymentMode::from($mode), 'count' => $g->count(), 'paise' => $g->sum(fn (Payment $p): int => $p->amount_paise->paise)])
            ->sortByDesc('paise')->values()->all();
        $byCollector = $payments->groupBy(fn (Payment $p): string => $p->collector !== null ? $p->collector->name : 'Online (gateway)')
            ->map(fn (Collection $g, string $name): array => ['name' => $name, 'count' => $g->count(), 'paise' => $g->sum(fn (Payment $p): int => $p->amount_paise->paise)])
            ->sortByDesc('paise')->values()->all();
        $total = $payments->sum(fn (Payment $p): int => $p->amount_paise->paise);

        return ['byMode' => $byMode, 'byCollector' => $byCollector, 'count' => $payments->count(), 'paise' => $total, 'refunded' => $refunded, 'net' => $total - $refunded];
    }

    /**
     * Students with overdue installments, oldest due first, aged 0–30 / 31–60 / 60+ days.
     *
     * @return Collection<int, array{invoice: StudentFee, overdue: int<1, max>, outstanding: int, since: Carbon, days: int, bucket: string}>
     */
    public function defaulters(?int $courseId = null, ?Carbon $today = null): Collection
    {
        $today ??= today();

        return StudentFee::query()
            ->with(['student.user:id,name', 'student.course:id,code', 'student.division.semester:id,number', 'installments'])
            ->where('status', FeeStatus::Overdue)
            ->when($courseId !== null, fn ($q) => $q->whereHas('student', fn ($s) => $s->where('course_id', $courseId)))
            ->get()
            ->map(function (StudentFee $invoice) use ($today): array {
                $overdue = $invoice->installments->filter(fn (FeeInstallment $i): bool => $i->isOverdue($today));
                /** @var Carbon $since */
                $since = $overdue->min('due_date') ?? $today;
                $days = (int) $since->diffInDays($today);

                return [
                    'invoice' => $invoice,
                    'overdue' => $overdue->sum(fn (FeeInstallment $i): int => $i->outstanding()->paise),
                    'outstanding' => $invoice->outstanding()->paise,
                    'since' => $since,
                    'days' => $days,
                    'bucket' => self::bucket($days),
                ];
            })
            ->filter(fn (array $row): bool => $row['overdue'] > 0)
            ->sortByDesc('days')->values();
    }

    public static function bucket(int $days): string
    {
        return match (true) {
            $days <= 30 => '0–30 days',
            $days <= 60 => '31–60 days',
            default => '60+ days',
        };
    }

    /**
     * Billed vs collected per head for a year. An invoice's paid principal is
     * spread over its heads in proportion to their amounts.
     *
     * @return list<array{head: string, billed: int, collected: int}>
     */
    public function headWise(int $yearId): array
    {
        $invoices = StudentFee::query()->with('items')->where('academic_year_id', $yearId)->where('status', '!=', FeeStatus::Cancelled)->get();
        $billed = [];
        $collected = [];

        foreach ($invoices as $invoice) {
            $weights = $invoice->items->mapWithKeys(fn (StudentFeeItem $i): array => [$i->id => $i->amount_paise->paise])->filter()->all();

            if ($weights === []) {
                continue;
            }

            $shares = FeeMath::split($invoice->paid_paise->paise, $weights);

            foreach ($invoice->items as $item) {
                $billed[$item->fee_head_id] = ($billed[$item->fee_head_id] ?? 0) + $item->amount_paise->paise;
                $collected[$item->fee_head_id] = ($collected[$item->fee_head_id] ?? 0) + ($shares[$item->id] ?? 0);
            }
        }

        $names = FeeHead::query()->whereIn('id', array_keys($billed))->pluck('name', 'id');

        return collect($billed)->map(fn (int $paise, int $headId): array => ['head' => (string) $names[$headId], 'billed' => $paise, 'collected' => $collected[$headId] ?? 0])
            ->sortBy('head')->values()->all();
    }

    /**
     * Principal still to come in, by month of due date (overdue on its own line).
     *
     * @return list<array{label: string, count: int, paise: int}>
     */
    public function forecast(?Carbon $today = null): array
    {
        $today ??= today();
        $rows = FeeInstallment::query()->whereIn('status', [FeeStatus::Pending, FeeStatus::Partial, FeeStatus::Overdue])
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', FeeStatus::Cancelled))->orderBy('due_date')->get()
            ->filter(fn (FeeInstallment $i): bool => $i->principalDue()->isPositive())
            ->groupBy(fn (FeeInstallment $i): string => $i->due_date->lt($today) ? '0 Overdue' : $i->due_date->format('Y-m'));

        return $rows->map(fn (Collection $g, string $key): array => [
            'label' => $key === '0 Overdue' ? 'Overdue' : Carbon::createFromFormat('Y-m', $key)->format('F Y'),
            'count' => $g->count(),
            'paise' => $g->sum(fn (FeeInstallment $i): int => $i->principalDue()->paise),
        ])->sortKeys()->values()->all();
    }

    /**
     * Do payments, receipts and allocations agree? For received payments in
     * the range: amount = allocated (net of reversals) + refunded + unallocated,
     * every payment has one receipt of the same amount.
     *
     * @return array{payments: int, count: int, receipts: int, allocated: int, refunded: int, unallocated: int, initiated: int, failed: int,
     *     issues: list<string>, matches: bool}
     */
    public function reconciliation(Carbon $from, Carbon $to): array
    {
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $payments = Payment::query()->with(['receipt', 'allocations'])
            ->whereIn('status', [PaymentStatus::Captured, PaymentStatus::Refunded])->whereBetween('paid_at', $range)->get();
        $issues = [];
        $allocated = 0;
        $unallocated = 0;

        foreach ($payments as $payment) {
            $net = $payment->allocations->sum(fn ($a): int => $a->amount_paise->paise + $a->fine_paise->paise);
            $left = $payment->amount_paise->paise - $net - $payment->refunded_paise->paise;
            $allocated += $net;
            $unallocated += $left;

            if ($payment->receipt === null) {
                $issues[] = 'Payment #'.$payment->id.' ('.$payment->reference_no.') has no receipt.';
            } elseif (! $payment->receipt->amount_paise->equals($payment->amount_paise)) {
                $issues[] = 'Receipt '.$payment->receipt->receipt_no.' does not match its payment amount.';
            }

            if ($left < 0) {
                $issues[] = 'Payment #'.$payment->id.' has more allocated than received.';
            } elseif ($left > 0 && ! $payment->refunds()->where('status', ApprovalStatus::Requested)->exists()) {
                $issues[] = 'Payment #'.$payment->id.' has '.Money::ofPaise($left)->format().' not allocated and no refund request.';
            }

            if ($payment->mode === PaymentMode::Online && $payment->razorpay_payment_id === null) {
                $issues[] = 'Online payment #'.$payment->id.' is captured without a gateway payment id.';
            }
        }

        $orphanReceipts = Receipt::query()->where('type', ReceiptType::Payment)->whereBetween('issued_at', $range)
            ->whereHas('payment', fn ($q) => $q->whereNotIn('status', [PaymentStatus::Captured, PaymentStatus::Refunded]))->count();

        if ($orphanReceipts > 0) {
            $issues[] = $orphanReceipts.' receipt(s) belong to payments that were not received.';
        }

        $paise = $payments->sum(fn (Payment $p): int => $p->amount_paise->paise);
        $receipts = $payments->sum(fn (Payment $p): int => $p->receipt !== null ? $p->receipt->amount_paise->paise : 0);
        $refunded = $payments->sum(fn (Payment $p): int => $p->refunded_paise->paise);
        $stale = now()->subMinutes((int) setting('fees.online_expiry_minutes', 30));

        return [
            'payments' => $paise,
            'count' => $payments->count(),
            'receipts' => $receipts,
            'allocated' => $allocated,
            'refunded' => $refunded,
            'unallocated' => $unallocated,
            'initiated' => Payment::query()->where('status', PaymentStatus::Initiated)->where('created_at', '<', $stale)->count(),
            'failed' => Payment::query()->where('status', PaymentStatus::Failed)->whereBetween('created_at', $range)->count(),
            'issues' => $issues,
            'matches' => $issues === [] && $paise === $receipts && $paise === $allocated + $refunded + $unallocated,
        ];
    }
}
