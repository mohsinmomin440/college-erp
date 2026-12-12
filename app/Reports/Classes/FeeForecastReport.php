<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Fees\FeeReportService;
use App\Support\Money;

final class FeeForecastReport extends AbstractReport
{
    public function __construct(private readonly FeeReportService $fees) {}

    public function key(): string
    {
        return 'fees.forecast';
    }

    public function title(): string
    {
        return 'Fee Receivables Forecast';
    }

    public function description(): string
    {
        return 'Unpaid principal grouped by overdue status and upcoming due month.';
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
        return [];
    }

    public function build(array $filters, User $actor): array
    {
        $list = $this->fees->forecast();
        $rows = [];
        $totalPaise = 0;

        foreach ($list as $item) {
            $totalPaise += $item['paise'];
            $rows[] = [
                $item['label'],
                $item['count'],
                Money::ofPaise($item['paise'])->format(),
            ];
        }

        return [
            'headings' => ['Period', 'Installments', 'Principal Due'],
            'rows' => $rows,
            'summary' => [
                'Total Receivable' => Money::ofPaise($totalPaise)->format(),
            ],
        ];
    }
}
