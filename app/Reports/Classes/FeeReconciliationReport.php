<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Fees\FeeReportService;
use App\Support\Money;

final class FeeReconciliationReport extends AbstractReport
{
    public function __construct(private readonly FeeReportService $fees) {}

    public function key(): string
    {
        return 'fees.reconciliation';
    }

    public function title(): string
    {
        return 'Fee Reconciliation';
    }

    public function description(): string
    {
        return 'Captured payments vs receipts issued, installment allocations, refunds, and stale gateway orders.';
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Fees;
    }

    public function legacyRoute(): string
    {
        return 'fees.reports';
    }

    protected function permits(User $user): bool
    {
        return $user->can('fees.view');
    }

    public function filterSchema(User $actor): array
    {
        return [
            'from' => ['type' => 'date', 'label' => 'From date', 'default' => today()->startOfMonth()->toDateString()],
            'to' => ['type' => 'date', 'label' => 'To date', 'default' => today()->toDateString()],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $from = $this->parseDate($filters['from'] ?? null, today()->startOfMonth());
        $to = $this->parseDate($filters['to'] ?? null, today());
        $data = $this->fees->reconciliation($from, $to);

        $rows = [
            ['Captured payments', $data['count'], Money::ofPaise($data['payments'])->format()],
            ['Issued receipts', '—', Money::ofPaise($data['receipts'])->format()],
            ['Allocated to installments', '—', Money::ofPaise($data['allocated'])->format()],
            ['Refunded amount', '—', Money::ofPaise($data['refunded'])->format()],
            ['Unallocated principal', '—', Money::ofPaise($data['unallocated'])->format()],
            ['Stale initiated orders', $data['initiated'], '—'],
            ['Failed gateway attempts', $data['failed'], '—'],
            ['Reconciliation issues', count($data['issues']), $data['issues'] !== [] ? implode('; ', $data['issues']) : 'None'],
        ];

        return [
            'headings' => ['Check', 'Count', 'Amount / Detail'],
            'rows' => $rows,
            'summary' => [
                'Balanced' => $data['matches'] ? 'Yes' : 'Discrepancy detected',
                'Issues' => (string) count($data['issues']),
            ],
        ];
    }
}
