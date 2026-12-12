<?php

declare(strict_types=1);

namespace App\Reports\Classes;

use App\Enums\ReportCategory;
use App\Models\User;
use App\Services\Fees\FeeReportService;
use App\Support\Money;

final class FeeHeadWiseReport extends AbstractReport
{
    public function __construct(private readonly FeeReportService $fees) {}

    public function key(): string
    {
        return 'fees.head-wise';
    }

    public function title(): string
    {
        return 'Fee Head-wise Collection';
    }

    public function description(): string
    {
        return 'Billed vs proportional principal collected per fee head in the selected academic year.';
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
        $yearId = $this->defaultYearId();

        return [
            'academic_year_id' => ['type' => 'select', 'label' => 'Academic year', 'options' => $this->yearOptions(), 'default' => $yearId !== null ? (string) $yearId : ''],
        ];
    }

    public function build(array $filters, User $actor): array
    {
        $yearId = $this->intFilter($filters['academic_year_id'] ?? null) ?? $this->defaultYearId() ?? 0;
        $data = $this->fees->headWise($yearId);
        $rows = [];
        $billedTotal = 0;
        $collectedTotal = 0;

        foreach ($data as $item) {
            $billed = $item['billed'];
            $collected = $item['collected'];
            $billedTotal += $billed;
            $collectedTotal += $collected;

            $rows[] = [
                $item['head'],
                Money::ofPaise($billed)->format(),
                Money::ofPaise($collected)->format(),
                Money::ofPaise(max(0, $billed - $collected))->format(),
            ];
        }

        return [
            'headings' => ['Fee Head', 'Billed', 'Collected', 'Outstanding'],
            'rows' => $rows,
            'summary' => [
                'Total Billed' => Money::ofPaise($billedTotal)->format(),
                'Total Collected' => Money::ofPaise($collectedTotal)->format(),
            ],
        ];
    }
}
