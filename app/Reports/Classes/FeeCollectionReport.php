<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Fees\FeeReportService;
use App\Support\Money;

final class FeeCollectionReport extends AbstractReport
{
    public function __construct(private readonly FeeReportService $fees) {}

    public function key(): string
    {
        return 'fees.collection';
    }

    public function title(): string
    {
        return 'Daily Fee Collection';
    }

    public function description(): string
    {
        return 'Captured fee receipts grouped by payment mode and counter collector.';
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
        $data = $this->fees->collection($from, $to);

        $rows = [];

        foreach ($data['byMode'] as $modeRow) {
            $rows[] = ['By mode', $modeRow['mode']->label(), $modeRow['count'], Money::ofPaise($modeRow['paise'])->format()];
        }

        foreach ($data['byCollector'] as $colRow) {
            $rows[] = ['By collector', $colRow['name'], $colRow['count'], Money::ofPaise($colRow['paise'])->format()];
        }

        return [
            'headings' => ['Breakdown', 'Mode / Collector', 'Payments', 'Amount'],
            'rows' => $rows,
            'summary' => [
                'Payments' => (string) $data['count'],
                'Gross Collected' => Money::ofPaise($data['paise'])->format(),
                'Refunded' => Money::ofPaise($data['refunded'])->format(),
                'Net Collected' => Money::ofPaise($data['net'])->format(),
            ],
        ];
    }
}
